// Real isolated template author, sample answer roundtrip and immutable version review.
import assert from 'node:assert/strict';
import { mkdir } from 'node:fs/promises';
import { chromium } from 'playwright-core';
assert.equal(process.env.APP_ENV, 'testing');
assert.equal(process.env.DB_DATABASE, 'elcomware_freshcheck');
assert.equal(process.env.TEMPLATE_WORKFLOW, '1');
const base = new URL(process.env.BASE ?? 'http://127.0.0.1:8000').origin;
assert.ok(['127.0.0.1', 'localhost'].includes(new URL(base).hostname));
const out = process.env.SHOTS;
if (out) await mkdir(out, { recursive: true });
const browser = await chromium.launch({
    executablePath: process.env.CHROME,
    headless: true,
});
try {
    const c = await browser.newContext({
        viewport: { width: 1440, height: 900 },
    });
    await c.route('**/*', (r) =>
        new URL(r.request().url()).origin === base ? r.continue() : r.abort(),
    );
    const p = await c.newPage();
    p.setDefaultTimeout(12000);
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
    if ((await menu.getAttribute('aria-expanded')) !== 'true')
        await menu.click();
    const light = p.getByRole('radio', { name: 'Light', exact: true });
    if ((await light.getAttribute('aria-checked')) !== 'true')
        await light.click();
    if ((await menu.getAttribute('aria-expanded')) === 'true')
        await menu.click();
    await p
        .getByRole('button', { name: 'Review templates', exact: true })
        .click();
    await p
        .getByRole('button', { name: 'New review template', exact: true })
        .click();
    const title = 'QA review template ' + Date.now();
    await p.getByLabel('Name · EN', { exact: true }).fill(title);
    await p
        .getByLabel('Name · FR', { exact: true })
        .fill('Modèle de contrôle qualité');
    const choose = async (label, value) => {
        await p
            .getByRole('button', { name: new RegExp('^' + label + ' ·') })
            .click();
        await p.getByRole('option', { name: value, exact: true }).click();
    };
    await choose('Answer type', 'Rich-text answer');
    await choose('Scoring', 'Manual rubric');
    await p
        .getByLabel('Rubric level · EN', { exact: true })
        .nth(0)
        .fill('Needs support');
    await p
        .getByLabel('Rubric level · EN', { exact: true })
        .nth(1)
        .fill('Meets expectations');
    await p.getByLabel('Question weight (%)', { exact: true }).fill('50');
    await p
        .getByRole('button', { name: 'Preview sample answer', exact: true })
        .click();
    const editor = p.getByRole('textbox', { name: 'Rich-text sample answer' });
    await editor.waitFor();
    await editor.fill('Evidence link');
    await editor.press('Control+a');
    await p.getByRole('button', { name: 'Bold', exact: true }).click();
    await p.getByRole('button', { name: 'Italic', exact: true }).click();
    await p.getByRole('button', { name: 'Underline', exact: true }).click();
    await p.getByRole('button', { name: 'Insert link', exact: true }).click();
    await p
        .getByLabel('Link URL', { exact: true })
        .fill('https://example.org/evidence');
    await p.getByRole('button', { name: 'Apply', exact: true }).click();
    await editor.press('End');
    await editor.press('Enter');
    await p.getByRole('button', { name: 'Bullet list', exact: true }).click();
    await editor.pressSequentially('Evidence point');
    await editor.press('Enter');
    await editor.press('Enter');
    await p.getByRole('button', { name: 'Numbered list', exact: true }).click();
    await editor.pressSequentially('First measurement');
    const verified = p.waitForResponse(
        (r) =>
            r.request().method() === 'POST' &&
            r.url().includes('/templates/preview-answer'),
    );
    await p
        .getByRole('button', { name: 'Verify sample answer', exact: true })
        .click();
    const checked = await verified;
    if (checked.status() !== 200)
        throw Error(
            JSON.stringify({
                status: checked.status(),
                response: await checked.text(),
                request: checked.request().postData(),
            }),
        );
    const payload = JSON.stringify((await checked.json()).content);
    for (const type of [
        'bold',
        'italic',
        'underline',
        'link',
        'bulletList',
        'orderedList',
    ])
        assert.ok(
            payload.includes('"type":"' + type + '"'),
            type + ' absent from JSON',
        );
    await p.getByText('Sample format verified', { exact: true }).waitFor();
    if (out) await p.screenshot({ path: out + '/rich-answer.png' });
    await p
        .getByRole('button', { name: 'Close sample answer', exact: true })
        .click();
    await p.getByRole('button', { name: 'Add question', exact: true }).click();
    await p
        .getByLabel('Question · EN', { exact: true })
        .fill('Select evidence');
    await choose('Answer type', 'Multiple choice');
    await p.getByLabel('Option · EN', { exact: true }).nth(0).fill('Record');
    await p.getByLabel('Option · EN', { exact: true }).nth(1).fill('Feedback');
    await choose('Scoring', 'Choice scoring');
    await p.getByLabel('Question weight (%)', { exact: true }).fill('50');
    // Add exact scored combination, others default to explicit zero.
    const combination = p
        .locator('.suite-card')
        .filter({
            has: p.getByRole('heading', {
                name: 'Exact choice combinations',
                exact: true,
            }),
        })
        .last();
    await combination.getByRole('button', { name: 'Add', exact: true }).click();
    await combination.getByLabel('Record', { exact: true }).check();
    await combination.getByLabel('Feedback', { exact: true }).check();
    await combination.getByLabel('Score (%)', { exact: true }).fill('100');
    if (out) await p.screenshot({ path: out + '/choice-scoring.png' });
    await p.getByRole('button', { name: 'Save draft', exact: true }).click();
    await p.waitForURL(
        (u) =>
            u.pathname.endsWith('/templates') && u.searchParams.has('template'),
    );
    await p
        .getByRole('button', { name: 'Publish template', exact: true })
        .waitFor();
    await p
        .getByRole('button', { name: 'Publish template', exact: true })
        .click();
    await p.waitForURL((u) => u.searchParams.has('version'));
    await p
        .getByRole('heading', {
            name: 'Published review template',
            exact: true,
        })
        .waitFor();
    const version1 = new URL(p.url()).searchParams.get('version');
    await p
        .getByRole('button', { name: 'Edit as new version', exact: true })
        .click();
    await p.getByLabel('Name · EN', { exact: true }).fill(title + ' revised');
    await p.getByRole('button', { name: 'Save draft', exact: true }).click();
    await p.waitForURL(
        (u) => u.searchParams.has('template') && !u.searchParams.has('version'),
    );
    await p
        .getByRole('button', { name: 'Publish template', exact: true })
        .click();
    await p.waitForURL((u) => u.searchParams.has('version'));
    const version2 = new URL(p.url()).searchParams.get('version');
    assert.notEqual(version1, version2);
    await choose('Version', 'Version 1');
    await p.waitForURL((u) => u.searchParams.get('version') === version1);
    assert.equal(
        await p.getByLabel('Name · EN', { exact: true }).inputValue(),
        title,
    );
    if (out) await p.screenshot({ path: out + '/published-v1.png' });
    await p.setViewportSize({ width: 390, height: 900 });
    await menu.click();
    await p.locator('.ws-account button[lang="fr"]').click();
    if ((await menu.getAttribute('aria-expanded')) !== 'true')
        await menu.click();
    const dark = p.getByRole('radio', { name: 'Sombre', exact: true });
    if ((await dark.getAttribute('aria-checked')) !== 'true')
        await dark.click();
    if ((await menu.getAttribute('aria-expanded')) === 'true')
        await menu.click();
    await p
        .getByRole('heading', { name: 'Modèle publié', exact: true })
        .waitFor();
    assert.ok(
        await p.evaluate(
            () => document.documentElement.scrollWidth <= innerWidth,
        ),
    );
    if (out) await p.screenshot({ path: out + '/published-fr-phone-dark.png' });
    console.log(
        JSON.stringify({
            title,
            version1,
            version2,
            structuredMarksAndLists: true,
            versionHistory: true,
            status: 'passed',
        }),
    );
} finally {
    await browser.close();
}
