// The standard synthetic seed intentionally contains editable setup placeholders.
// They must not be rendered as public contact details.
import assert from 'node:assert/strict';
import { mkdir } from 'node:fs/promises';
import { chromium } from 'playwright-core';
const base = new URL(process.env.BASE ?? 'http://127.0.0.1:8000').origin;
assert.ok(['127.0.0.1', 'localhost'].includes(new URL(base).hostname));
assert.ok(process.env.CHROME);
const out = process.env.SHOTS;
if (out) await mkdir(out, { recursive: true });
const b = await chromium.launch({
    executablePath: process.env.CHROME,
    headless: true,
});
try {
    for (const width of [1440, 1180, 390])
        for (const lang of ['en', 'fr'])
            for (const theme of ['light', 'dark']) {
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
                try {
                    assert.equal(
                        (
                            await p.goto(`${base}/${lang}/`, {
                                waitUntil: 'networkidle',
                            })
                        ).status(),
                        200,
                    );
                    const info = p.locator('.foot .ew-contacts');
                    await info.waitFor();
                    const content = await info.innerText();
                    assert.ok(
                        content.includes('Lomé, Togo'),
                        'Keep the configured city',
                    );
                    assert.ok(
                        !/\[(Street address|PO Box|Adresse|Boîte postale)\]|XX XX|@elcomware\.example/i.test(
                            content,
                        ),
                    );
                    assert.equal(
                        await info
                            .locator('a[href^="tel:"],a[href^="mailto:"]')
                            .count(),
                        0,
                    );
                    assert.equal(
                        await p.locator('html').getAttribute('data-theme'),
                        theme,
                    );
                    if (out)
                        await p.locator('footer.foot').screenshot({
                            path: `${out}/${lang}-${width}-${theme}.png`,
                        });
                    console.log(
                        JSON.stringify({
                            lang,
                            width,
                            theme,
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
