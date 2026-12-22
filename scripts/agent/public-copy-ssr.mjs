// Read-only public copy and careers SSR regression on a seeded isolated site.
// Install playwright-core separately; BASE must be loopback, CHROME local.
import assert from 'node:assert/strict';
import { chromium } from 'playwright-core';
const base = new URL(process.env.BASE ?? 'http://127.0.0.1:8000').origin;
assert.ok(['127.0.0.1', 'localhost'].includes(new URL(base).hostname));
assert.ok(process.env.CHROME);
const b = await chromium.launch({
    executablePath: process.env.CHROME,
    headless: true,
});
let failures = 0;
try {
    for (const lang of ['en', 'fr']) {
        for (const js of [false, true]) {
            const c = await b.newContext({
                javaScriptEnabled: js,
                viewport: { width: 1440, height: 900 },
            });
            await c.route('**/*', (r) =>
                new URL(r.request().url()).origin === base
                    ? r.continue()
                    : r.abort(),
            );
            const p = await c.newPage();
            try {
                await p.goto(base + '/' + lang + '/privacy/', {
                    waitUntil: 'networkidle',
                });
                const main = await p.locator('main').innerText();
                const expected =
                    lang === 'en' ? 'Your information' : 'Vos informations';
                assert.ok(
                    main.includes(expected),
                    'Privacy header is not production copy',
                );
                assert.doesNotMatch(
                    main,
                    /prototype|demo CRM|demonstration of the|démonstration du futur|CRM de démonstration|données fictifs|fictional names/i,
                );
                await p.goto(base + '/' + lang + '/careers/', {
                    waitUntil: 'networkidle',
                });
                const meta = await p
                    .locator('meta[name="description"]')
                    .getAttribute('content');
                assert.ok(
                    meta?.includes(
                        lang === 'en'
                            ? 'discover our recruitment process'
                            : 'étapes du recrutement',
                    ),
                );
                assert.doesNotMatch(
                    meta ?? '',
                    /sample application|demo application|candidature de démonstration/i,
                );
                if (!js)
                    assert.doesNotMatch(
                        await p.locator('main').innerText(),
                        /demo application|candidature de démonstration/i,
                    );
                await p.goto(
                    base + '/' + lang + '/careers/?job=missing-probe',
                    { waitUntil: 'networkidle' },
                );
                assert.ok(
                    (await p.locator('main').innerText()).includes(
                        lang === 'en'
                            ? 'This role is no longer available.'
                            : 'Ce poste n’est plus disponible.',
                    ),
                );
                if (js) {
                    await p.locator('.vac-board .vac-all').first().click();
                    await p.waitForURL((u) => !u.searchParams.has('job'));
                    assert.ok(
                        (await p.locator('#vac-title').innerText()).includes(
                            lang === 'en' ? 'Open positions' : 'Postes ouverts',
                        ),
                    );
                }
                await p.goto(base + '/' + lang + '/work/', {
                    waitUntil: 'networkidle',
                });
                const work = await p.locator('main').innerText();
                assert.ok(
                    work.includes(
                        lang === 'en'
                            ? 'Explore our design concepts'
                            : 'Découvrez nos concepts',
                    ),
                );
                console.log(lang, js ? 'JS' : 'SSR', 'PASS');
            } catch (e) {
                failures++;
                console.log(lang, js ? 'JS' : 'SSR', String(e));
            } finally {
                await c.close();
            }
        }
    }
} finally {
    await b.close();
}
process.exitCode = failures ? 1 : 0;
