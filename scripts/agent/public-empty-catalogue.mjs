// Run against a disposable, migrated workspace with no published entries.
// Install playwright-core separately; CHROME must point to a local Chromium.
// BASE must be a loopback URL and Inertia SSR must be running.
// With EXPECT_OFFER_TITLE, exercise a disposable published offer instead.
import assert from 'node:assert/strict';
import { chromium } from 'playwright-core';

const base = new URL(process.env.BASE ?? 'http://127.0.0.1:8000');
assert.ok(
    ['127.0.0.1', 'localhost'].includes(base.hostname),
    'Use a disposable local site',
);
assert.ok(process.env.CHROME, 'Set CHROME to a local Chromium executable');

const browser = await chromium.launch({
    executablePath: process.env.CHROME,
    headless: true,
});
try {
    for (const [lang, action] of [
        ['en', 'Discuss a project'],
        ['fr', 'Parler d’un projet'],
    ]) {
        for (const javaScriptEnabled of [false, true]) {
            const context = await browser.newContext({ javaScriptEnabled });
            await context.route('**/*', (route) =>
                new URL(route.request().url()).origin === base.origin
                    ? route.continue()
                    : route.abort(),
            );
            try {
                const page = await context.newPage();
                const response = await page.goto(
                    new URL('/' + lang + '/pricing/', base).href,
                    {
                        waitUntil: 'networkidle',
                    },
                );
                assert.equal(response.status(), 200);
                if (javaScriptEnabled) {
                    await page
                        .locator('#front[data-hydrated="true"]')
                        .waitFor();
                }
                const main = page.locator('main').first();
                const visible = await main.innerText();
                if (process.env.EXPECT_OFFER_TITLE) {
                    assert.ok(visible.includes(process.env.EXPECT_OFFER_TITLE));
                    assert.ok((await page.locator('.fr-offers').count()) > 0);
                } else {
                    assert.ok(visible.includes(action));
                    assert.equal(await page.locator('.fr-offers').count(), 0);
                }
                console.log(
                    lang,
                    javaScriptEnabled ? 'hydrated' : 'SSR',
                    'PASS',
                );
            } finally {
                await context.close();
            }
        }
    }
} finally {
    await browser.close();
}
