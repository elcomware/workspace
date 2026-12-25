// Real loopback public journey: offer catalogue -> detail -> contact prefill, without submission.
import assert from 'node:assert/strict';
import { mkdir } from 'node:fs/promises';
import { chromium } from 'playwright-core';
const base = new URL(process.env.BASE ?? 'http://127.0.0.1:8000').origin;
assert.ok(['127.0.0.1', 'localhost'].includes(new URL(base).hostname));
assert.ok(process.env.CHROME);
const entries = (await (await fetch(base + '/api/public')).json()).entries;
const offers = entries.filter(
    (e) =>
        e.kind === 'offer' &&
        /^[a-zA-Z0-9-]{1,48}$/.test(e.id) &&
        e.published.en.title &&
        e.published.fr.title,
);
assert.ok(offers.length, 'Seed at least one bilingual published offer');
const b = await chromium.launch({
    executablePath: process.env.CHROME,
    headless: true,
});
const out = process.env.SHOTS;
if (out) await mkdir(out, { recursive: true });
try {
    for (const width of [1440, 1180, 390])
        for (const theme of ['light', 'dark'])
            for (const lang of ['en', 'fr']) {
                const c = await b.newContext({
                    viewport: { width, height: 900 },
                });
                await c.addInitScript((theme) => {
                    localStorage.setItem(
                        'ew-privacy-v1',
                        JSON.stringify({
                            version: 1,
                            rememberAppearance: true,
                        }),
                    );
                    localStorage.setItem('ew-theme-v2', theme);
                }, theme);
                await c.route('**/*', (r) =>
                    new URL(r.request().url()).origin === base
                        ? r.continue()
                        : r.abort(),
                );
                const p = await c.newPage();
                const errors = [];
                p.on('pageerror', (e) => errors.push(e.message));
                try {
                    assert.equal(
                        (
                            await p.goto(base + '/' + lang + '/pricing/', {
                                waitUntil: 'networkidle',
                            })
                        ).status(),
                        200,
                    );
                    await p.locator('#front[data-hydrated="true"]').waitFor();
                    const link = p
                        .locator('.fr-offers.is-current a[href*="/offers/"]')
                        .first();
                    await link.waitFor();
                    const href = await link.getAttribute('href');
                    const id = href.split('/').filter(Boolean).at(-1);
                    const offer = offers.find((e) => e.id === id);
                    assert.ok(offer, 'Catalogue link must be authoritative');
                    await Promise.all([
                        p.waitForURL('**' + href),
                        link.click(),
                    ]);
                    await p.waitForLoadState('networkidle');
                    assert.equal(
                        (await p.locator('h1').innerText()).trim(),
                        offer.published[lang].title,
                    );
                    assert.equal(
                        await p
                            .locator('link[rel="canonical"]')
                            .getAttribute('href'),
                        base + href,
                    );
                    assert.ok(
                        (await p.title()).includes(offer.published[lang].title),
                    );
                    assert.ok(
                        await p.evaluate(
                            () =>
                                document.documentElement.scrollWidth <=
                                innerWidth,
                        ),
                    );
                    assert.equal(
                        await p.locator('html').getAttribute('data-theme'),
                        theme,
                    );
                    if (out)
                        await p.screenshot({
                            path: `${out}/${lang}-${width}-${theme}.png`,
                            fullPage: true,
                        });
                    const cta = p.locator('.offer-next a.btn');
                    const target = new URL(
                        await cta.getAttribute('href'),
                        base,
                    );
                    assert.equal(target.searchParams.get('offers'), id);
                    assert.equal(
                        target.searchParams.get('service'),
                        offer.published.service,
                    );
                    await Promise.all([
                        p.waitForURL(
                            (url) => url.pathname === '/' + lang + '/contact/',
                        ),
                        cta.click(),
                    ]);
                    await p.waitForLoadState('networkidle');
                    assert.equal(
                        new URL(p.url()).searchParams.get('offers'),
                        id,
                    );
                    await p
                        .locator('.requested-items')
                        .waitFor({ state: 'visible' });
                    assert.ok(
                        (await p.locator('#brief-items').innerText()).includes(
                            offer.published[lang].title,
                        ),
                    );
                    assert.equal(
                        await p.locator('#service').inputValue(),
                        offer.published.service,
                    );
                    assert.deepEqual(errors, []);
                    console.log(
                        JSON.stringify({
                            lang,
                            width,
                            theme,
                            id,
                            status: 'passed',
                        }),
                    );
                } finally {
                    await c.close();
                }
            }
} finally {
    await b.close();
}
