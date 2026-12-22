// Actual read-only reviewer roster preview. Uses only the isolated seeded app.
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
    const c = await b.newContext({ viewport: { width: 1440, height: 900 } });
    await c.route('**/*', (r) =>
        new URL(r.request().url()).origin === base ? r.continue() : r.abort(),
    );
    const p = await c.newPage();
    p.setDefaultTimeout(10000);
    await p.goto(base + '/login', { waitUntil: 'networkidle' });
    await p.locator('input[name=email]').fill('test@example.com');
    await p.locator('input[name=password]').fill('password');
    await p.locator('button[type=submit]').click();
    await p.waitForURL((u) => u.pathname !== '/login');
    const path = '/work/elcomware-studio/performance';
    await p.goto(base + path, { waitUntil: 'networkidle' });
    const menu = p.locator('button.ws-person');
    const openMenu = async () => {
        if ((await menu.getAttribute('aria-expanded')) !== 'true')
            await menu.click();
    };
    const closeMenu = async () => {
        if ((await menu.getAttribute('aria-expanded')) === 'true')
            await menu.click();
    };
    for (const lang of ['fr', 'en']) {
        await openMenu();
        const choice = p.locator(`.ws-account button[lang="${lang}"]`);
        if ((await choice.getAttribute('aria-pressed')) !== 'true')
            await choice.click();
        await closeMenu();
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
            for (const width of [1440, 1180, 390]) {
                await p.setViewportSize({ width, height: 900 });
                await p
                    .getByRole('button', {
                        name:
                            lang === 'fr'
                                ? 'Aperçu des évalués'
                                : 'Preview roster',
                        exact: true,
                    })
                    .click();
                await p.locator('[data-roster-state="ready"]').waitFor();
                assert.ok(
                    await p.evaluate(
                        () =>
                            document.documentElement.scrollWidth <= innerWidth,
                    ),
                );
                if (out)
                    await p.screenshot({
                        path: `${out}/${lang}-${width}-${theme}.png`,
                    });
                await p
                    .getByRole('button', {
                        name: lang === 'fr' ? 'Annuler' : 'Cancel',
                        exact: true,
                    })
                    .click();
                console.log(
                    JSON.stringify({ lang, theme, width, status: 'passed' }),
                );
            }
            await p.setViewportSize({ width: 1440, height: 900 });
        }
    }
    await p
        .getByRole('button', { name: 'Preview roster', exact: true })
        .click();
    await p.locator('[data-roster-state="ready"]').waitFor();
    const date = p.locator('.review-roster input[type=date]');
    const current = await date.inputValue();
    const orgData = await p.evaluate(
        async ({ path, current }) => {
            const result = await fetch(
                path +
                    '/review-roster?' +
                    new URLSearchParams({
                        scope: 'organization',
                        date: current,
                    }),
                { headers: { Accept: 'application/json' } },
            );
            if (!result.ok) throw Error('Roster request failed');
            return result.json();
        },
        { path, current },
    );
    const scope = p
        .locator('.review-roster button[aria-haspopup=listbox]')
        .first();
    const choose = async (scopeLabel, option) => {
        await scope.click();
        await p.getByRole('option', { name: scopeLabel, exact: true }).click();
        const next = p
            .locator('.review-roster button[aria-haspopup=listbox]')
            .nth(1);
        await next.click();
        await p
            .getByRole('option', { name: option, exact: true })
            .first()
            .click();
        await p.locator('[data-roster-state="ready"]').waitFor();
    };
    const individual = orgData.options.individual.find(
        (x) => x.name === 'Kofi Agbeko',
    );
    assert.ok(individual);
    await choose('Individual', individual.name);
    assert.match(
        await p.locator('[data-roster-state="ready"]').innerText(),
        /Kofi Agbeko/,
    );
    const unit = orgData.options.unit[0];
    assert.ok(unit);
    await choose('Unit', unit.name);
    await p.getByLabel('Include subunits').check();
    await p.locator('[data-roster-state="ready"]').waitFor();
    assert.ok(orgData.options.team.length, 'Seeded team is required');
    await choose('Team', orgData.options.team[0].name);
    await date.fill('2025-01-01');
    await p.locator('[data-roster-state="ready"]').waitFor();
    assert.match(
        await p.locator('.review-roster').innerText(),
        /Historical reporting lines/,
    );
    await date.fill(current);
    await p.locator('[data-roster-state="ready"]').waitFor();
    console.log(
        JSON.stringify({
            scope: 'individual, unit, descendants, team, historical, current',
            status: 'passed',
        }),
    );
    await p.getByRole('button', { name: 'Cancel', exact: true }).click();
    await p.route('**/review-roster?*', (route) => route.abort(), { times: 1 });
    await p
        .getByRole('button', { name: 'Preview roster', exact: true })
        .click();
    await p
        .getByRole('alert')
        .filter({ hasText: 'Could not load the review roster.' })
        .waitFor();
    assert.equal(await p.locator('[data-roster-state="ready"]').count(), 0);
    await p.getByRole('button', { name: 'Try again', exact: true }).click();
    await p.locator('[data-roster-state="ready"]').waitFor();
    console.log(
        JSON.stringify({
            networkFailure: 'no stale rows; retry recovers',
            status: 'passed',
        }),
    );
    // A -> B -> A with B interrupted and both responses delayed.
    await p.route(
        '**/review-roster?*',
        async (route) => {
            await new Promise((resolve) => setTimeout(resolve, 850));
            await route.continue().catch(() => {});
        },
        { times: 2 },
    );
    const pendingB = p.waitForRequest((request) =>
        request.url().includes('review-roster?date=2025-01-01'),
    );
    await date.fill('2025-01-01');
    await pendingB;
    const pendingA = p.waitForRequest((request) =>
        request.url().includes('review-roster?date=' + current),
    );
    await date.fill(current);
    await pendingA;
    assert.equal(await p.locator('[data-roster-state="ready"]').count(), 0);
    await p.getByRole('status').filter({ hasText: 'Loading…' }).waitFor();
    await p.locator('[data-roster-state="ready"]').waitFor();
    console.log(
        JSON.stringify({
            race: 'A-B-A delayed responses do not reuse old result',
            status: 'passed',
        }),
    );
} finally {
    await b.close();
}
