// Browser test of the immutable internal reference in the real, synthetic Studio library.
import assert from 'node:assert/strict';
import { mkdir } from 'node:fs/promises';
import { chromium } from 'playwright-core';
const base = new URL(process.env.BASE ?? 'http://127.0.0.1:8000').origin;
assert.ok(['127.0.0.1', 'localhost'].includes(new URL(base).hostname));
assert.ok(process.env.CHROME);
const reference = process.env.REFERENCE;
assert.match(reference ?? '', /^DOC-\d{4}-\d+$/);
const out = process.env.SHOTS;
if (out) await mkdir(out, { recursive: true });
const b = await chromium.launch({
    executablePath: process.env.CHROME,
    headless: true,
});
try {
    const c = await b.newContext({ viewport: { width: 1440, height: 900 } });
    await c.route('**/*', (r) =>
        new URL(r.request().url()).origin === base ? r.continue() : r.abort(),
    );
    const p = await c.newPage();
    await p.goto(base + '/login', { waitUntil: 'networkidle' });
    await p.locator('input[name=email]').fill('test@example.com');
    await p.locator('input[name=password]').fill('password');
    await p.locator('button[type=submit]').click();
    await p.waitForURL((u) => u.pathname !== '/login');
    await p.goto(base + '/work/elcomware-studio/documents', {
        waitUntil: 'networkidle',
    });
    const menu = p.locator('button.ws-person');
    async function openMenu() {
        if ((await menu.getAttribute('aria-expanded')) !== 'true')
            await menu.click();
    }
    async function closeMenu() {
        if ((await menu.getAttribute('aria-expanded')) === 'true')
            await menu.click();
    }
    for (const lang of ['en', 'fr']) {
        await openMenu();
        const choice = p.locator(`.ws-account button[lang="${lang}"]`);
        if ((await choice.getAttribute('aria-pressed')) !== 'true')
            await choice.click();
        await p
            .getByRole('button', {
                name: lang === 'fr' ? 'Bibliothèque' : 'Library',
                exact: true,
            })
            .waitFor();
        await closeMenu();
        await p
            .getByRole('button', {
                name: lang === 'fr' ? 'Bibliothèque' : 'Library',
                exact: true,
            })
            .click();
        for (const theme of ['light', 'dark']) {
            await openMenu();
            const radio = p.getByRole('radio', {
                name:
                    lang === 'fr'
                        ? theme === 'light'
                            ? 'Clair'
                            : 'Sombre'
                        : theme === 'light'
                          ? 'Light'
                          : 'Dark',
                exact: true,
            });
            if ((await radio.getAttribute('aria-checked')) !== 'true')
                await radio.click();
            await closeMenu();
            await p.waitForFunction(
                (theme) => document.documentElement.dataset.theme === theme,
                theme,
            );
            for (const width of [1440, 1180, 390]) {
                await p.setViewportSize({ width, height: 900 });
                await p
                    .getByText(reference, { exact: true })
                    .first()
                    .waitFor({ state: 'visible' });
                assert.ok(
                    (await p.locator('.ew-table').innerText()).includes(
                        'Reference QA document',
                    ),
                );
                await p
                    .locator(
                        `[aria-label="${lang === 'fr' ? 'Réf. interne' : 'Internal reference'}: ${reference}"]`,
                    )
                    .waitFor({ state: 'visible' });
                assert.ok(
                    await p.evaluate(
                        () =>
                            document.documentElement.scrollWidth <= innerWidth,
                    ),
                );
                if (out)
                    await p.screenshot({
                        path: `${out}/${lang}-${width}-${theme}.png`,
                        fullPage: false,
                    });
                console.log(
                    JSON.stringify({
                        lang,
                        width,
                        theme,
                        reference,
                        status: 'passed',
                    }),
                );
            }
            await p.setViewportSize({ width: 1440, height: 900 });
        }
    }
    await openMenu();
    const en = p.locator('.ws-account button[lang="en"]');
    if ((await en.getAttribute('aria-pressed')) !== 'true') await en.click();
    await p.getByRole('button', { name: 'Library', exact: true }).waitFor();
    await openMenu();
    const light = p.getByRole('radio', { name: 'Light', exact: true });
    if ((await light.getAttribute('aria-checked')) !== 'true')
        await light.click();
    await closeMenu();
    await p.getByRole('button', { name: 'Library', exact: true }).click();
    const search = p.locator('.ew-table input[type="search"]');
    await search.fill(reference);
    await p
        .getByText('Lomé Academy Launch Readiness Letter', { exact: true })
        .waitFor({ state: 'hidden' });
    await p
        .getByText(reference, { exact: true })
        .first()
        .waitFor({ state: 'visible' });
    await search.fill('');
    await p
        .getByText('Lomé Academy Launch Readiness Letter', { exact: true })
        .first()
        .waitFor({ state: 'visible' });
    await p
        .getByRole('button', { name: 'Choose columns', exact: true })
        .click();
    const choice = p.getByRole('checkbox', {
        name: 'Internal reference',
        exact: true,
    });
    await choice.check();
    await p
        .getByRole('columnheader', { name: /Internal reference/ })
        .waitFor({ state: 'visible' });
    await choice.uncheck();
    console.log('Reference search and optional column passed');
    await c.close();
} finally {
    await b.close();
}
