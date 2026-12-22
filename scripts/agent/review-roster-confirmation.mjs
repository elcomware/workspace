// Synthetic-only real confirmation workflow, not a launch.
import assert from 'node:assert/strict';
import { mkdir } from 'node:fs/promises';
import { chromium } from 'playwright-core';

assert.equal(process.env.APP_ENV, 'testing');
assert.equal(process.env.DB_DATABASE, 'elcomware_freshcheck');
assert.equal(process.env.REVIEW_CONFIRM, '1');
const base = new URL(process.env.BASE ?? 'http://127.0.0.1:8000').origin;
assert.ok(['127.0.0.1', 'localhost'].includes(new URL(base).hostname));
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
    await menu.click();
    const en = p.locator('.ws-account button[lang="en"]');
    if ((await en.getAttribute('aria-pressed')) !== 'true') await en.click();
    if ((await menu.getAttribute('aria-expanded')) === 'true')
        await menu.click();
    await p
        .getByRole('button', { name: 'Preview roster', exact: true })
        .click();
    await p.locator('[data-roster-state="ready"]').waitFor();
    // Fresh groups may fill peers in bulk; a reopened proposal already has assignments.
    if (
        !(await p
            .getByRole('status')
            .filter({ hasText: /Confirmed proposal/ })
            .isVisible())
    ) {
        const bulk = p
            .locator('button[aria-haspopup=listbox]')
            .filter({ hasText: 'Peer for missing assignments' })
            .first();
        await bulk.click();
        await p
            .getByRole('option', { name: 'Nadia Ouedraogo', exact: true })
            .click();
        await p
            .getByRole('button', { name: 'Fill missing peers', exact: true })
            .click();
    }
    // Amina has no recorded manager. Choose distinct manager and peer intentionally.
    const edit = async (name) => {
        await p
            .getByRole('button', {
                name: 'Edit reviewers for ' + name,
                exact: true,
            })
            .click();
        const form = p.locator('[data-roster-editor]');
        await form.waitFor();
        return form;
    };
    const pick = async (form, index, name) => {
        await form.locator('button[aria-haspopup=listbox]').nth(index).click();
        await p.getByRole('option', { name, exact: true }).click();
    };
    let form = await edit('Amina Mensah');
    await pick(form, 0, 'Kofi Agbeko');
    await pick(form, 1, 'Nadia Ouedraogo');
    assert.equal(
        await p
            .getByRole('button', { name: 'Confirm roster', exact: true })
            .isEnabled(),
        false,
    );
    if (out) await p.screenshot({ path: out + '/override-editor.png' });
    const reason =
        'Confirmed reporting responsibility for review ' + Date.now() + '.';
    await form.locator('textarea').fill(reason);
    // A filter change must not silently discard an unconfirmed override.
    p.once('dialog', (dialog) => dialog.dismiss());
    await p
        .locator('.review-roster button[aria-haspopup=listbox]')
        .first()
        .click();
    await p.getByRole('option', { name: 'Individual', exact: true }).click();
    assert.equal(await form.locator('textarea').inputValue(), reason);
    await form.getByRole('button', { name: 'Done', exact: true }).click();
    form = await edit('Kofi Agbeko');
    await pick(form, 1, 'Nadia Ouedraogo');
    await form.getByRole('button', { name: 'Done', exact: true }).click();
    form = await edit('Nadia Ouedraogo');
    await pick(form, 1, 'Kofi Agbeko');
    await form.getByRole('button', { name: 'Done', exact: true }).click();
    assert.equal(
        await p
            .getByRole('button', { name: 'Confirm roster', exact: true })
            .isEnabled(),
        true,
    );
    if (out) await p.screenshot({ path: out + '/ready-desktop.png' });
    const response = p.waitForResponse(
        (r) =>
            r.request().method() === 'POST' &&
            r.url().includes('/review-roster'),
    );
    await p
        .getByRole('button', { name: 'Confirm roster', exact: true })
        .click();
    const saved = await response;
    assert.ok([200, 201].includes(saved.status()));
    const proposal = await saved.json();
    assert.ok(proposal.id);
    await p
        .getByText('Confirmed proposal ' + proposal.id, { exact: true })
        .waitFor();
    if (out) await p.screenshot({ path: out + '/confirmed-desktop.png' });
    await p.setViewportSize({ width: 390, height: 900 });
    assert.ok(
        await p.evaluate(
            () => document.documentElement.scrollWidth <= innerWidth,
        ),
    );
    if (out) await p.screenshot({ path: out + '/confirmed-phone.png' });
    // The same live editor remains usable in French dark mode on a phone.
    await menu.click();
    const fr = p.locator('.ws-account button[lang="fr"]');
    if ((await fr.getAttribute('aria-pressed')) !== 'true') await fr.click();
    if ((await menu.getAttribute('aria-expanded')) !== 'true')
        await menu.click();
    const dark = p.getByRole('radio', { name: 'Sombre', exact: true });
    if ((await dark.getAttribute('aria-checked')) !== 'true')
        await dark.click();
    if ((await menu.getAttribute('aria-expanded')) === 'true')
        await menu.click();
    await p
        .getByText('Proposition ' + proposal.id + ' confirmée', { exact: true })
        .waitFor();
    await p
        .getByRole('button', {
            name: 'Modifier les évaluateurs de Amina Mensah',
            exact: true,
        })
        .click();
    const french = p.locator('[data-roster-editor]');
    await french.waitFor();
    assert.match(await french.innerText(), /Motif du changement/);
    assert.equal(await french.locator('textarea').inputValue(), reason);
    assert.ok(
        await p.evaluate(
            () => document.documentElement.scrollWidth <= innerWidth,
        ),
    );
    if (out)
        await p.screenshot({
            path: out + '/override-editor-fr-phone-dark.png',
        });
    console.log(
        JSON.stringify({
            proposalId: proposal.id,
            subjects: 3,
            explicitOverride: true,
            status: 'passed',
        }),
    );
} finally {
    await b.close();
}
