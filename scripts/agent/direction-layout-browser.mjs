// Actual authenticated browser verification on an isolated synthetic workspace.
// BASE=http://127.0.0.1:8891 CHROME=/path/to/chromium SHOT_DIR=/tmp/proof node scripts/agent/direction-layout-browser.mjs
import assert from 'node:assert/strict';
import { mkdir } from 'node:fs/promises';
import { chromium } from 'playwright-core';

const base = new URL(process.env.BASE ?? 'http://127.0.0.1:8891').origin;
assert.ok(['127.0.0.1', 'localhost'].includes(new URL(base).hostname));
assert.ok(process.env.CHROME);
const directory = process.env.SHOT_DIR;
if (directory) await mkdir(directory, { recursive: true });
const browser = await chromium.launch({
    executablePath: process.env.CHROME,
    headless: true,
    args: ['--no-sandbox'],
});
try {
    const context = await browser.newContext({
        viewport: { width: 1440, height: 900 },
        reducedMotion: 'reduce',
    });
    await context.route('**/*', (route) =>
        new URL(route.request().url()).origin === base
            ? route.continue()
            : route.abort(),
    );
    const page = await context.newPage();
    const errors = [];
    page.on('pageerror', (error) => errors.push(error.message));
    await page.goto(base + '/login', { waitUntil: 'networkidle' });
    await page.locator('input[name=email]').fill('test@example.com');
    await page.locator('input[name=password]').fill('password');
    await page.locator('button[type=submit]').click();
    await page.waitForURL((url) => url.pathname !== '/login');
    const root = base + '/work/elcomware-studio';
    const screens = [
        ['strategy', '/strategy'],
        ['units', '/strategy?view=units'],
        ['entities', '/access/entities'],
        ['reporting', '/reporting'],
    ];
    const menu = page.locator('button.ws-person');
    async function openMenu() {
        if ((await menu.getAttribute('aria-expanded')) !== 'true')
            await menu.click();
    }
    async function closeMenu() {
        if ((await menu.getAttribute('aria-expanded')) === 'true')
            await menu.click();
    }
    await page.goto(root + '/strategy', { waitUntil: 'networkidle' });
    for (const lang of ['en', 'fr']) {
        await page.setViewportSize({ width: 1440, height: 900 });
        await openMenu();
        const choice = page.locator('.ws-account button[lang="' + lang + '"]');
        if ((await choice.getAttribute('aria-pressed')) !== 'true')
            await choice.click();
        await closeMenu();
        for (const theme of ['light', 'dark']) {
            await page.setViewportSize({ width: 1440, height: 900 });
            await openMenu();
            const radio = page.getByRole('radio', {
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
            await page.waitForFunction(
                (theme) => document.documentElement.dataset.theme === theme,
                theme,
            );
            for (const [name, path] of screens.filter(
                ([name]) => !process.env.SCREEN || name === process.env.SCREEN,
            )) {
                const screen = await context.newPage();
                screen.on('pageerror', (error) => errors.push(error.message));
                await screen.setViewportSize({ width: 1440, height: 900 });
                const response = await screen.goto(root + path, {
                    waitUntil: 'networkidle',
                });
                assert.equal(response.status(), 200);
                await screen.waitForFunction(
                    (theme) => document.documentElement.dataset.theme === theme,
                    theme,
                );
                await screen.waitForFunction(
                    (lang) => document.documentElement.lang.startsWith(lang),
                    lang,
                );
                for (const width of [1440, 1180, 390]) {
                    await screen.setViewportSize({ width, height: 900 });
                    await screen.waitForTimeout(120);
                    assert.ok(
                        await screen.evaluate(
                            () =>
                                document.documentElement.scrollWidth <=
                                innerWidth + 1,
                        ),
                        name + ' overflows at ' + width,
                    );
                    if (name === 'strategy' && width === 1440) {
                        const left = await screen
                            .locator('.dir-kpis')
                            .boundingBox();
                        const right = await screen
                            .locator('.dir-overview-decisions')
                            .boundingBox();
                        assert.ok(
                            left &&
                                right &&
                                Math.abs(left.y - right.y) < 2 &&
                                left.x < right.x,
                        );
                        const risk = await screen
                            .locator('.dir-overview-watch')
                            .boundingBox();
                        const onTrack = await screen
                            .locator('.dir-overview-ontrack')
                            .boundingBox();
                        assert.ok(
                            risk && onTrack && Math.abs(risk.y - onTrack.y) < 2,
                        );
                        assert.equal(
                            await screen.locator('.dir-kpis > a').count(),
                            4,
                        );
                        assert.equal(
                            await screen
                                .locator(
                                    '[data-orientation="horizontal"] [role=tablist] [aria-current=page]',
                                )
                                .count(),
                            1,
                        );
                    }
                    if (directory)
                        await screen.screenshot({
                            path:
                                directory +
                                '/' +
                                name +
                                '-' +
                                lang +
                                '-' +
                                theme +
                                '-' +
                                width +
                                '.png',
                            fullPage: false,
                        });
                    console.log(name, lang, theme, width, 'PASS');
                }
                await screen.close();
            }
        }
    }
    assert.deepEqual(errors, []);
    console.log(
        'Authenticated browser views: no page errors or viewport overflow.',
    );
} finally {
    await browser.close();
}
