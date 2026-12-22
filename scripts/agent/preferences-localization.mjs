// Real seeded account preference read/save regression. Local synthetic fixture only.
import assert from 'node:assert/strict';
import { mkdir } from 'node:fs/promises';
import { chromium } from 'playwright-core';
const base = new URL(process.env.BASE ?? 'http://127.0.0.1:18080').origin;
assert.equal(base, 'http://127.0.0.1:18080');
assert.equal(process.env.APP_ENV, 'testing');
assert.equal(process.env.DB_DATABASE, 'elcomware_freshcheck');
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
    await p.goto(base + '/settings/appearance', { waitUntil: 'networkidle' });
    const menu = p.locator('button.ws-person');
    async function openMenu() {
        if ((await menu.getAttribute('aria-expanded')) !== 'true')
            await menu.click();
    }
    async function closeMenu() {
        if ((await menu.getAttribute('aria-expanded')) === 'true')
            await menu.click();
    }
    for (const lang of ['fr', 'en']) {
        await openMenu();
        const choice = p.locator(`.ws-account button[lang="${lang}"]`);
        if ((await choice.getAttribute('aria-pressed')) !== 'true')
            await choice.click();
        await closeMenu();
        if (out)
            await p.screenshot({ path: out + '/' + lang + '-initial.png' });
        await p
            .getByRole('heading', {
                name: lang === 'fr' ? 'Préférences' : 'Preferences',
                exact: true,
            })
            .waitFor();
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
                if (width > 800)
                    assert.equal(
                        await p.locator('.ws-crumb strong').innerText(),
                        lang === 'fr' ? 'Mon compte' : 'My account',
                    );
                assert.equal(
                    await p.locator('.ac-grid form select').count(),
                    0,
                );
                assert.equal(
                    await p
                        .locator('.ac-grid form button[aria-haspopup=listbox]')
                        .count(),
                    4,
                );
                assert.ok(
                    await p.evaluate(
                        () =>
                            document.documentElement.scrollWidth <= innerWidth,
                    ),
                );
                if (out)
                    await p.screenshot({
                        path:
                            out +
                            '/' +
                            lang +
                            '-' +
                            theme +
                            '-' +
                            width +
                            '.png',
                    });
                console.log(
                    JSON.stringify({ lang, theme, width, status: 'passed' }),
                );
            }
            await p.setViewportSize({ width: 1440, height: 900 });
        }
    }
    await openMenu();
    const light = p.getByRole('radio', { name: 'Light', exact: true });
    if ((await light.getAttribute('aria-checked')) !== 'true')
        await light.click();
    await closeMenu();
    const form = p.locator('.ac-grid form');
    const combobox = form.locator('button[aria-haspopup=listbox]');
    await form.getByRole('button', { name: 'Dark', exact: true }).click();
    await p.waitForFunction(
        () => document.documentElement.dataset.theme === 'dark',
    );
    assert.equal(
        await form
            .getByRole('button', { name: 'Dark', exact: true })
            .getAttribute('aria-pressed'),
        'true',
    );
    await p
        .getByRole('button', { name: 'Help with Preferences settings' })
        .focus();
    await p
        .getByText('Choose your theme, regional format and unread indicator.', {
            exact: true,
        })
        .waitFor();
    await p.keyboard.press('Escape');
    await combobox.nth(1).focus();
    await p.keyboard.press('ArrowDown');
    const search = p.getByRole('combobox', { name: 'Time zone', exact: true });
    await search.fill('Africa/Accra');
    assert.equal(await p.getByRole('option').count(), 1);
    await search.press('Enter');
    await combobox.nth(2).click();
    await p
        .getByRole('option', { name: '12-hour (2:30 PM)', exact: true })
        .click();
    await combobox.nth(3).click();
    await p
        .getByRole('option', { name: 'Hide unread indicator', exact: true })
        .click();
    await form.getByRole('button', { name: 'Save preferences' }).click();
    await p.getByText('Preferences saved.', { exact: true }).waitFor();
    await p.reload({ waitUntil: 'networkidle' });
    assert.equal(
        await form
            .getByRole('button', { name: 'Dark', exact: true })
            .getAttribute('aria-pressed'),
        'true',
    );
    assert.match(await combobox.nth(1).innerText(), /Africa\/Accra/);
    assert.match(await combobox.nth(2).innerText(), /12-hour/);
    assert.match(await combobox.nth(3).innerText(), /Hide unread/);
    if (out) await p.screenshot({ path: out + '/saved-preferences.png' });
    const fresh = await b.newContext({
        viewport: { width: 1440, height: 900 },
    });
    await fresh.route('**/*', (r) =>
        new URL(r.request().url()).origin === base ? r.continue() : r.abort(),
    );
    const q = await fresh.newPage();
    await q.goto(base + '/login', { waitUntil: 'networkidle' });
    await q.locator('input[name=email]').fill('test@example.com');
    await q.locator('input[name=password]').fill('password');
    await q.locator('button[type=submit]').click();
    await q.waitForURL((u) => u.pathname !== '/login');
    await q.goto(base + '/settings/appearance', { waitUntil: 'networkidle' });
    await q.waitForFunction(
        () => document.documentElement.dataset.theme === 'dark',
    );
    const qForm = q.locator('.ac-grid form');
    assert.equal(
        await qForm
            .getByRole('button', { name: 'Dark', exact: true })
            .getAttribute('aria-pressed'),
        'true',
    );
    await qForm.locator('button[aria-haspopup=listbox]').nth(1).click();
    await q
        .getByRole('combobox', { name: 'Time zone', exact: true })
        .fill('Africa/Lome');
    await q.getByRole('option', { name: 'Africa/Lome', exact: true }).click();
    await qForm.getByRole('button', { name: 'Save preferences' }).click();
    await q.getByText('Preferences saved.', { exact: true }).waitFor();
    await q.reload({ waitUntil: 'networkidle' });
    assert.equal(
        await qForm
            .getByRole('button', { name: 'Dark', exact: true })
            .getAttribute('aria-pressed'),
        'true',
    );
    await fresh.close();
    await p.reload({ waitUntil: 'networkidle' });
    // Restore the seeded preference values used by subsequent browser checks.
    await form.getByRole('button', { name: 'Light', exact: true }).click();
    await combobox.nth(1).click();
    await p.getByRole('option', { name: 'Africa/Lome', exact: true }).click();
    await combobox.nth(2).click();
    await p
        .getByRole('option', { name: '24-hour (14:30)', exact: true })
        .click();
    await combobox.nth(3).click();
    await p
        .getByRole('option', { name: 'Show unread indicator', exact: true })
        .click();
    await form.getByRole('button', { name: 'Save preferences' }).click();
    await p.getByText('Preferences saved.', { exact: true }).waitFor();
    await p.reload({ waitUntil: 'networkidle' });
    assert.match(await combobox.nth(1).innerText(), /Africa\/Lome/);
    assert.match(await combobox.nth(2).innerText(), /24-hour/);
    assert.match(await combobox.nth(3).innerText(), /Show unread/);
    assert.equal(
        await form
            .getByRole('button', { name: 'Light', exact: true })
            .getAttribute('aria-pressed'),
        'true',
    );
    console.log(
        JSON.stringify({
            workflow: 'preferences persisted and restored',
            status: 'passed',
        }),
    );
} finally {
    await b.close();
}
