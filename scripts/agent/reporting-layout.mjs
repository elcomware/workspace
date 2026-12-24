// Run against an isolated seeded workspace, never a live site.
// BASE=http://127.0.0.1:8000 CHROME=/path/to/chromium node scripts/agent/reporting-layout.mjs
import assert from 'node:assert/strict';
import { chromium } from 'playwright-core';

const base = new URL(process.env.BASE ?? 'http://127.0.0.1:8000').origin;
assert.ok(['127.0.0.1', 'localhost'].includes(new URL(base).hostname));
assert.ok(process.env.CHROME, 'Set CHROME to the Chromium executable');
const browser = await chromium.launch({ executablePath: process.env.CHROME });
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
    await page.goto(base + '/login');
    await page.locator('input[name=email]').fill('test@example.com');
    await page.locator('input[name=password]').fill('password');
    await page.locator('button[type=submit]').click();
    await page.waitForURL((url) => url.pathname !== '/login');
    await page.goto(base + '/work/elcomware-studio/reporting');
    const menu = page.locator('button.ws-person');
    if ((await menu.getAttribute('aria-expanded')) !== 'true')
        await menu.click();
    const lang = page.locator('.ws-account button[lang="en"]');
    if ((await lang.getAttribute('aria-pressed')) !== 'true')
        await lang.click();
    if ((await menu.getAttribute('aria-expanded')) === 'true')
        await menu.click();
    await page.waitForFunction(() =>
        document.documentElement.lang.startsWith('en'),
    );
    await page.evaluate(() => document.fonts.ready);
    const sections = {
        metrics: page.locator('.rep-metrics'),
        sales: page.locator('section').filter({
            has: page.getByRole('heading', {
                name: 'Sales pipeline',
                exact: true,
            }),
        }),
        billing: page.locator('.rep-graph'),
        delivery: page.locator('section').filter({
            has: page.getByRole('heading', {
                name: 'Delivery by task',
                exact: true,
            }),
        }),
    };
    const bounds = async () =>
        Object.fromEntries(
            await Promise.all(
                Object.entries(sections).map(async ([name, loc]) => [
                    name,
                    await loc.boundingBox(),
                ]),
            ),
        );
    await sections.billing.waitFor();
    const desktop = await bounds();
    const close = (a, b) =>
        assert.ok(Math.abs(a - b) <= 4, `${a} should align with ${b}`);
    close(desktop.metrics.y, desktop.sales.y);
    close(desktop.metrics.height, desktop.sales.height);
    close(desktop.billing.height, desktop.delivery.height);
    const metricShare =
        desktop.metrics.width / (desktop.metrics.width + desktop.sales.width);
    assert.ok(
        metricShare >= 0.24 && metricShare <= 0.28,
        'Compact metrics should occupy about 26%',
    );
    assert.ok(
        desktop.billing.height < 340,
        'Invoice chart must leave room for the project table',
    );
    const donut = await page.locator('.rep-ring').boundingBox();
    assert.ok(donut.width >= 150, 'Delivery donut should be legible');
    const hole = await page.locator('.rep-ring > span').boundingBox();
    assert.ok(
        hole && Math.abs(hole.width - hole.height) < 2,
        'Donut centre must be circular',
    );
    assert.ok(
        hole.width / donut.width > 0.68 && hole.width / donut.width < 0.78,
        'Donut centre must remain proportional',
    );

    assert.ok(
        await page.locator('.rep-axis').isVisible(),
        'Pipeline should show its count scale',
    );
    assert.ok(
        await page.locator('.rep-scope').isVisible(),
        'Billing filter scope should be visible',
    );
    assert.equal(
        await page.locator('.rep-breadcrumb').innerText(),
        'Direction / Reporting',
    );
    assert.ok(
        desktop.metrics.x < desktop.sales.x,
        'Summary belongs to the left of pipeline',
    );
    close(desktop.billing.y, desktop.delivery.y);
    assert.ok(
        desktop.billing.x < desktop.delivery.x,
        'Billing belongs to the left of delivery',
    );
    assert.ok(
        desktop.billing.y >=
            Math.max(
                desktop.metrics.y + desktop.metrics.height,
                desktop.sales.y + desktop.sales.height,
            ) -
                4,
    );
    assert.ok(
        (
            await page
                .getByRole('heading', {
                    name: 'Project performance',
                    exact: true,
                })
                .boundingBox()
        ).y >=
            desktop.billing.y + desktop.billing.height - 4,
    );
    const metricBefore = await sections.metrics.innerText();
    const salesBefore = await sections.sales.innerText();
    const deliveryBefore = await sections.delivery.innerText();
    await page.getByRole('button', { name: /Billing period/ }).click();
    await page.getByRole('option', { name: '3 months', exact: true }).click();
    await page.locator('.rep-plot button').nth(2).waitFor();
    assert.equal(await page.locator('.rep-plot button').count(), 3);
    await page.locator('.rep-plot button').first().click();
    assert.equal(
        await page
            .locator('.rep-plot button')
            .first()
            .getAttribute('aria-pressed'),
        'true',
    );
    await page
        .getByRole('button', { name: 'Show period', exact: true })
        .click();
    assert.equal(
        await page
            .locator('.rep-plot button')
            .first()
            .getAttribute('aria-pressed'),
        'false',
    );
    assert.equal(await sections.metrics.innerText(), metricBefore);
    assert.equal(await sections.sales.innerText(), salesBefore);
    assert.equal(await sections.delivery.innerText(), deliveryBefore);
    await page.setViewportSize({ width: 390, height: 844 });
    const mobile = await bounds();
    assert.ok(
        mobile.metrics.y < mobile.sales.y &&
            mobile.sales.y < mobile.billing.y &&
            mobile.billing.y < mobile.delivery.y,
    );
    assert.ok(
        await page.evaluate(
            () => document.documentElement.scrollWidth <= window.innerWidth + 1,
        ),
    );
    console.log(
        'Reporting geometry, mobile order and scoped billing period: PASS',
    );
} finally {
    await browser.close();
}
