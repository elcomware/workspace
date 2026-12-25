import { chromium } from 'playwright-core';
import { mkdirSync } from 'node:fs';
import assert from 'node:assert/strict';
// This exercises the seeded demo account and changes its locale only. Never run
// against production or the owner's data. Install playwright-core in a scratch
// review environment and supply the browser path and an explicit output folder.
const out = process.argv[2];
const base = process.env.BASE ?? 'http://127.0.0.1:8197';
const target = new URL(base);
if (
    process.env.WORKSPACE_SYNTHETIC_REVIEW !== '1' ||
    !out ||
    !process.env.BROWSER_EXECUTABLE ||
    !['127.0.0.1', 'localhost'].includes(target.hostname) ||
    target.protocol !== 'http:'
) {
    throw new Error(
        'Use only an isolated seeded loopback workspace: WORKSPACE_SYNTHETIC_REVIEW=1 BROWSER_EXECUTABLE=... BASE=http://127.0.0.1:8197 node scripts/agent/universal-tabs.browser.mjs <output-folder>',
    );
}
mkdirSync(out, { recursive: true });
const org = '/work/elcomware-studio';
const browser = await chromium.launch({
    executablePath: process.env.BROWSER_EXECUTABLE,
    headless: true,
    args: ['--no-sandbox'],
});
const cases = [
    ['en', 'light', 1440],
    ['fr', 'dark', 1440],
    ['en', 'dark', 390],
    ['fr', 'light', 390],
    ['fr', 'dark', 320],
];
const results = [];
for (const [locale, theme, width] of cases) {
    const context = await browser.newContext({
        viewport: { width, height: width < 600 ? 844 : 900 },
        reducedMotion: 'reduce',
        hasTouch: width < 500,
        isMobile: width < 500,
    });
    await context.addCookies([{ name: 'appearance', value: theme, url: base }]);
    await context.addInitScript(
        (t) => localStorage.setItem('appearance', t),
        theme,
    );
    const page = await context.newPage();
    const errors = [];
    page.on('pageerror', (e) => errors.push(e.message));
    try {
        await page.goto(base + '/login', {
            waitUntil: 'networkidle',
            timeout: 35000,
        });
        await page.locator('input[name=email]').fill('test@example.com');
        await page.locator('input[name=password]').fill('password');
        await page.locator('button[type=submit]').click();
        await page.waitForURL((u) => !u.pathname.startsWith('/login'), {
            timeout: 35000,
        });
        const response = await page.evaluate(async (locale) => {
            const tok = document.cookie
                .split('; ')
                .find((v) => v.startsWith('XSRF-TOKEN='))
                ?.split('=')
                .slice(1)
                .join('=');
            const r = await fetch('/settings/language', {
                method: 'PATCH',
                headers: {
                    'Content-Type': 'application/json',
                    'X-XSRF-TOKEN': decodeURIComponent(tok ?? ''),
                    Accept: 'application/json',
                },
                body: JSON.stringify({ locale }),
            });
            return r.status;
        }, locale);
        if (response !== 200) throw new Error('locale patch ' + response);
        for (const [name, path] of [
            ['strategy', org + '/strategy'],
            ['builder', org + '/publishing?view=pages'],
            ['cms', org + '/publishing'],
            ['locales', org + '/publishing?view=locales'],
            ['finance', org + '/finance?section=invoices'],
            ['team', org + '/people?view=team'],
            ['b4w', org + '/strategy/b4w/company/2?year=2027'],
        ]) {
            const startErrors = errors.length;
            try {
                const r = await page.goto(base + path, {
                    waitUntil: 'networkidle',
                    timeout: 35000,
                });
                if (r?.status() !== 200) throw new Error('HTTP ' + r?.status());
                if (name === 'cms') {
                    await page
                        .locator('.cms-wb-edit-row')
                        .first()
                        .click({ timeout: 15000 });
                    await page
                        .locator('.cms-wb-editor-tabs')
                        .waitFor({ timeout: 20000 });
                }
                if (
                    name === 'builder' &&
                    !(await page.locator('.pg-section-tabs').count())
                ) {
                    await page
                        .locator('.pg-outline .pg-row')
                        .first()
                        .click({ timeout: 10000 });
                }
                if (name !== 'b4w')
                    await page
                        .locator('[role=tablist] .ew-tab')
                        .first()
                        .waitFor({ timeout: 15000 });
                await page.waitForTimeout(150);
                const metrics = await page.evaluate(() => ({
                    vw: document.documentElement.clientWidth,
                    doc: document.documentElement.scrollWidth,
                    lang: document.documentElement.lang,
                    theme: document.documentElement.dataset.theme,
                    tabs: [...document.querySelectorAll('nav.ew-tabs')].map(
                        (list) => ({
                            label: list.getAttribute('aria-label'),
                            attached: list.dataset.attached,
                            listHeight: Math.round(
                                list.getBoundingClientRect().height,
                            ),
                            scroll: list.scrollWidth,
                            client: list.clientWidth,
                            items: [...list.querySelectorAll('.ew-tab')].map(
                                (el) => {
                                    const c = getComputedStyle(el),
                                        a = getComputedStyle(el, '::after');
                                    return {
                                        text: el.textContent?.trim(),
                                        selected:
                                            el.getAttribute('aria-selected'),
                                        height: Math.round(
                                            el.getBoundingClientRect().height,
                                        ),
                                        visual: Math.round(
                                            el.getBoundingClientRect().height -
                                                parseFloat(a.top || 0),
                                        ),
                                        shape: a.clipPath,
                                        opacity: a.opacity,
                                        fill: a.backgroundColor,
                                        shadow: c.boxShadow,
                                        tabClip: c.clipPath,
                                        disabled:
                                            el.getAttribute('aria-disabled'),
                                    };
                                },
                            ),
                        }),
                    ),
                }));
                let keyboard = 'not applicable';
                const active = page
                    .locator('nav.ew-tabs [aria-selected=true]')
                    .first();
                if (await active.count()) {
                    await active.focus();
                    let before = await page.evaluate(
                        () => document.activeElement.id,
                    );
                    await page.keyboard.press('End');
                    let after = await page.evaluate(
                        () => document.activeElement.id,
                    );
                    keyboard =
                        before !== after || after.endsWith('reviews')
                            ? 'End moved focus'
                            : 'End remained final';
                    const focus = await page.evaluate(() => ({
                        id: document.activeElement.id,
                        outline: getComputedStyle(document.activeElement)
                            .outlineStyle,
                    }));
                    keyboard += ` (${focus.outline})`;
                    await page.keyboard.press('Home');
                    await page
                        .locator('body')
                        .click({ position: { x: 1, y: 1 } })
                        .catch(() => {});
                }
                await page.screenshot({
                    path: `${out}/${name}-${locale}-${theme}-${width}.png`,
                    fullPage: true,
                });
                assert.equal(metrics.doc, metrics.vw, name + ' document width');
                assert.equal(metrics.theme, theme, name + ' theme');
                assert.equal(metrics.lang, locale, name + ' locale');
                assert.deepEqual(
                    errors.slice(startErrors),
                    [],
                    name + ' browser errors',
                );
                const items = metrics.tabs.flatMap((list) => list.items);
                if (name === 'b4w')
                    assert.equal(
                        items.length,
                        0,
                        'B4W reporting year must stay a filter',
                    );
                else assert.ok(items.length > 0, name + ' has genuine tabs');
                for (const item of items) {
                    assert.match(item.shape, /(?:polygon|shape)\(/);
                    assert.equal(item.tabClip, 'none');
                    assert.equal(item.shadow, 'none');
                    assert.ok(
                        item.visual >= 27 && item.visual <= 34,
                        JSON.stringify(item),
                    );
                    assert.ok(
                        width < 500 ? item.height >= 44 : item.height <= 35,
                        JSON.stringify(item),
                    );
                }
                if (items.length) assert.match(keyboard, /\(solid\)/);
                const report = {
                    name,
                    locale,
                    theme,
                    width,
                    metrics,
                    keyboard,
                    errors: errors.slice(startErrors),
                    status: 'ok',
                };
                console.log(JSON.stringify(report));
                results.push(report);
            } catch (e) {
                const rr = {
                    name,
                    locale,
                    theme,
                    width,
                    status: 'failed',
                    error: e.message,
                    errors: errors.slice(startErrors),
                };
                console.log(JSON.stringify(rr));
                results.push(rr);
                await page
                    .screenshot({
                        path: `${out}/${name}-${locale}-${theme}-${width}-error.png`,
                        fullPage: true,
                    })
                    .catch(() => {});
            }
        }
    } catch (e) {
        console.log(
            JSON.stringify({
                locale,
                theme,
                width,
                status: 'session-error',
                error: e.message,
            }),
        );
        results.push({ status: 'session-error', error: e.message });
    }
    await context.close();
}
await browser.close();
console.log(
    'TOTAL',
    results.length,
    'FAILURES',
    results.filter((r) => r.status !== 'ok').length,
);
if (results.some((r) => r.status !== 'ok')) process.exitCode = 1;
