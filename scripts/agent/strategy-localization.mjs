// Run against an isolated, seeded demo workspace with actual SSR and Chromium.
// Install playwright-core separately; never use real accounts or a live site.
import assert from 'node:assert/strict';
import { chromium } from 'playwright-core';
const base = new URL(process.env.BASE ?? 'http://127.0.0.1:8000').origin;
assert.ok(['127.0.0.1', 'localhost'].includes(new URL(base).hostname));
assert.ok(process.env.CHROME);
const browser = await chromium.launch({
    executablePath: process.env.CHROME,
    headless: true,
});
try {
    const context = await browser.newContext({
        viewport: { width: 1440, height: 900 },
    });
    await context.route('**/*', (r) =>
        new URL(r.request().url()).origin === base ? r.continue() : r.abort(),
    );
    const p = await context.newPage();
    await p.goto(base + '/login', { waitUntil: 'networkidle' });
    await p.locator('input[name=email]').fill('test@example.com');
    await p.locator('input[name=password]').fill('password');
    await p.locator('button[type=submit]').click();
    await p.waitForURL((u) => u.pathname != '/login');
    await p.goto(base + '/work/elcomware-studio/strategy', {
        waitUntil: 'networkidle',
    });
    const menu = p.locator('button.ws-person');
    async function choose(lang) {
        if ((await menu.getAttribute('aria-expanded')) !== 'true')
            await menu.click();
        const b = p.locator('.ws-account button[lang="' + lang + '"]');
        if ((await b.getAttribute('aria-pressed')) !== 'true') await b.click();
    }
    try {
        await choose('fr');
        await p
            .getByText('Stratégie', { exact: true })
            .first()
            .waitFor({ state: 'visible' });
        if ((await menu.getAttribute('aria-expanded')) === 'true')
            await menu.click();
        const nav = p.locator('nav.wn-rail');
        const text = await nav.innerText();
        console.log('French navigation:', text.replaceAll('\n', ' | '));
        if (process.env.SHOT)
            await p.screenshot({ path: process.env.SHOT, fullPage: false });
        assert.equal(
            await nav.getAttribute('aria-label'),
            'Navigation de la direction',
        );
        for (const label of [
            'Vue d’ensemble',
            'Carte stratégique',
            'Objectifs',
            'Indicateurs',
            'Initiatives',
            'Plan annuel',
            'Parties prenantes',
            'Revues',
        ])
            assert.ok(text.includes(label), label + ' absent');
        assert.ok(
            (await p.locator('body').innerText()).includes(
                'Better work for institutions',
            ),
            'Authored plan name changed',
        );
        const decisions = await p
            .locator('.dir-overview-decisions')
            .innerText();
        assert.ok(decisions.includes('Redressement'));
        assert.ok(decisions.includes('confiance'));
        assert.doesNotMatch(
            decisions,
            /Objective recovery|Initiative decision|Quarterly review/,
        );
        const perspectives = await p.locator('.dir-persp-list').innerText();
        assert.ok(perspectives.includes('Finances'));
        assert.ok(perspectives.includes('Notre activité est-elle viable ?'));
        assert.doesNotMatch(perspectives, /Are we financially sustainable/);
        assert.ok(
            (await p.locator('.dir-badge').allTextContents()).some(
                (label) => label.trim() === 'En retard',
            ),
            'French status badge absent',
        );
    } finally {
        await choose('en');
        await p
            .getByText('Strategy', { exact: true })
            .first()
            .waitFor({ state: 'visible' });
    }
    await context.close();
} finally {
    await browser.close();
}
