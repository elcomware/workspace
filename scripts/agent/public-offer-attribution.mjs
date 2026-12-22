// Real synthetic Contact submission with a current then retired offer, no external requests.
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { fileURLToPath } from 'node:url';
import { chromium } from 'playwright-core';
const base = new URL(process.env.BASE ?? 'http://127.0.0.1:8000').origin;
assert.ok(['127.0.0.1', 'localhost'].includes(new URL(base).hostname));
assert.ok(process.env.CHROME);
assert.equal(process.env.APP_ENV, 'testing');
assert.equal(process.env.DB_DATABASE, 'elcomware_freshcheck');
const run = randomBytes(6).toString('hex');
const fixture = fileURLToPath(
    new URL('./offer-attribution-fixture.php', import.meta.url),
);
const repo = fileURLToPath(new URL('../..', import.meta.url));
const call = (mode) =>
    execFileSync(process.env.PHP_BINARY ?? 'php', [fixture, repo, mode, run], {
        encoding: 'utf8',
    }).trim();
const alias = call('seed');
assert.equal(alias, `source-qa-${run}`);
const b = await chromium.launch({
    executablePath: process.env.CHROME,
    headless: true,
});
try {
    for (const language of ['en', 'fr', 'retired']) {
        const lang = language === 'retired' ? 'en' : language;
        const c = await b.newContext({
            viewport: { width: 1440, height: 900 },
        });
        await c.route('**/*', (r) =>
            new URL(r.request().url()).origin === base
                ? r.continue()
                : r.abort(),
        );
        const p = await c.newPage();
        p.setDefaultTimeout(12000);
        console.log(`Starting ${language}`);
        try {
            assert.equal(
                (
                    await p.goto(`${base}/${lang}/offers/${alias}/`, {
                        waitUntil: 'networkidle',
                    })
                ).status(),
                200,
            );
            await Promise.all([
                p.waitForURL(`**/${lang}/contact/**`),
                p.locator('.offer-next a.btn').click(),
            ]);
            await p.locator('.requested-items').waitFor({ state: 'visible' });
            console.log(`Loaded ${language}`);
            assert.ok(
                (await p.locator('#brief-items').innerText()).includes(
                    `Source QA ${run}`,
                ),
            );
            if (language === 'retired') assert.equal(call('retire'), 'retired');
            await p.locator('#goal').selectOption('launch');
            await p
                .locator('#objective')
                .fill(`Synthetic browser enquiry ${run}`);
            await p.locator('#timeframe').selectOption('flexible');
            await p.locator('#name').fill('Synthetic browser QA');
            await p.locator('#preferred').selectOption('email');
            await p
                .locator('#contact-detail')
                .fill(`qa-${run}-${language}@example.org`);
            const sent = p.waitForResponse(
                (r) =>
                    r.request().method() === 'POST' &&
                    new URL(r.url()).pathname === `/${lang}/contact`,
            );
            console.log(`Submitting ${language}`);
            await p.locator('#brief-submit').click();
            console.log(`Clicked ${language}`);
            const res = await sent;
            console.log(`Received ${language}: ${res.status()}`);
            const request = res.request().postDataJSON();
            console.log(
                JSON.stringify({
                    claimedSource: request.sourcePage,
                    sourceLanguage: request.sourceLanguage,
                    offerIds: request.offerIds,
                }),
            );
            assert.equal(request.sourcePage, `offers/${alias}`);
            assert.equal(request.sourceLanguage, lang);
            assert.deepEqual(request.offerIds, [alias]);
            assert.equal(res.status(), 201);
            // The actual success panel and stored receipt verify the browser consumed the response.

            await p.locator('#brief-success').waitFor({ state: 'visible' });
            console.log(JSON.stringify({ language, submitted: true }));
        } finally {
            await c.close();
        }
    }
    const receipt = JSON.parse(call('verify'));
    for (const lang of ['en', 'fr'])
        assert.deepEqual(receipt.rows[lang], {
            source: `offers/${alias}`,
            source_language: lang,
            offer: receipt.offer,
            selected: [receipt.offer],
            needs_preserved: true,
        });
    assert.deepEqual(receipt.rows.retired, {
        source: null,
        source_language: null,
        offer: null,
        selected: [],
        needs_preserved: true,
    });
    assert.deepEqual(receipt.source_result, {
        page: `offers/${alias}`,
        enquiries: 2,
        opportunities: 0,
    });
    console.log(
        JSON.stringify({
            verified_receipts: 3,
            current_source_count: 2,
            retired_text_preserved: true,
            retired_offer_excluded: true,
        }),
    );
} finally {
    await b.close();
}
