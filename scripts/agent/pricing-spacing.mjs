// Verify catalogue spacing in a disposable seeded loopback site.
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
    for (const width of [1440, 390])
        for (const lang of ['en', 'fr']) {
            const c = await b.newContext({ viewport: { width, height: 900 } });
            await c.route('**/*', (r) =>
                new URL(r.request().url()).origin === base
                    ? r.continue()
                    : r.abort(),
            );
            const p = await c.newPage();
            try {
                await p.goto(base + '/' + lang + '/pricing/', {
                    waitUntil: 'networkidle',
                });
                await p.locator('#front[data-hydrated="true"]').waitFor();
                const gap = await p.evaluate(() =>
                    Math.round(
                        document
                            .querySelector('#pricing')
                            .getBoundingClientRect().top -
                            document
                                .querySelector('.fr-planner > .short-hero')
                                .getBoundingClientRect().bottom,
                    ),
                );
                console.log(lang, width, gap);
                assert.ok(
                    gap >= 0 && gap <= 50,
                    'Pricing catalogue must follow header without a repeated masthead offset',
                );
            } catch (e) {
                failures++;
                console.log(String(e));
            } finally {
                await c.close();
            }
        }
} finally {
    await b.close();
}
process.exitCode = failures ? 1 : 0;
