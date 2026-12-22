// Verify the existing annual review workbench's actual bilingual list and setup controls.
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
    await p.goto(base + '/work/elcomware-studio/performance', {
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
    for (const lang of ['fr', 'en']) {
        await openMenu();
        const choice = p.locator(`.ws-account button[lang="${lang}"]`);
        if ((await choice.getAttribute('aria-pressed')) !== 'true')
            await choice.click();
        await closeMenu();
        const title = lang === 'fr' ? 'Entretiens annuels' : 'Annual reviews';
        await p
            .locator('.str-review h3')
            .filter({ hasText: title })
            .first()
            .waitFor({ state: 'visible' });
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
                    .getByRole('button', {
                        name:
                            lang === 'fr'
                                ? 'Nouvel entretien'
                                : 'New annual review',
                    })
                    .waitFor({ state: 'visible' });
                if (out)
                    await p.screenshot({
                        path: `${out}/${lang}-${width}-${theme}-list.png`,
                    });
                await p
                    .getByRole('button', {
                        name:
                            lang === 'fr'
                                ? 'Nouvel entretien'
                                : 'New annual review',
                    })
                    .click();
                await p.locator('.str-review form').waitFor();
                assert.equal(
                    await p.locator('.str-review form select').count(),
                    0,
                );
                assert.equal(
                    await p
                        .locator(
                            '.str-review form button[aria-haspopup="listbox"]',
                        )
                        .count(),
                    4,
                );
                assert.ok(
                    await p.locator('.str-review form .vc-date').isVisible(),
                );
                assert.ok(
                    await p.evaluate(
                        () =>
                            document.documentElement.scrollWidth <= innerWidth,
                    ),
                );
                if (out)
                    await p.screenshot({
                        path: `${out}/${lang}-${width}-${theme}-setup.png`,
                    });
                await p
                    .getByRole('button', {
                        name: lang === 'fr' ? 'Annuler' : 'Cancel',
                        exact: true,
                    })
                    .click();
                await p
                    .getByRole('button', {
                        name:
                            lang === 'fr'
                                ? 'Nouvel entretien'
                                : 'New annual review',
                    })
                    .waitFor();
                console.log(
                    JSON.stringify({ lang, width, theme, status: 'passed' }),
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

    // Seeded roster: Kofi reports to Amina, who has no recorded manager.
    await p.getByRole('button', { name: 'New annual review' }).click();
    const roster = p.locator('.str-review form button[aria-haspopup=listbox]');
    assert.match(await roster.nth(1).innerText(), /Amina Mensah/);
    await roster.nth(0).click();
    await p.getByRole('option', { name: /Amina Mensah/ }).click();
    assert.match(await roster.nth(1).innerText(), /Choose/);
    assert.match(await roster.nth(2).innerText(), /Choose/);
    await roster.nth(1).click();
    await p.getByRole('option', { name: 'Kofi Agbeko', exact: true }).click();
    await roster.nth(2).click();
    assert.equal(
        await p
            .getByRole('option', { name: 'Kofi Agbeko', exact: true })
            .count(),
        0,
    );
    await p
        .getByRole('option', { name: 'Nadia Ouedraogo', exact: true })
        .click();
    await roster.nth(0).click();
    await p.getByRole('option', { name: /Kofi Agbeko/ }).click();
    assert.match(await roster.nth(1).innerText(), /Amina Mensah/);
    assert.match(await roster.nth(2).innerText(), /Choose/);
    await roster.nth(2).click();
    await p
        .getByRole('option', { name: 'Nadia Ouedraogo', exact: true })
        .click();
    await roster.nth(1).click();
    await p
        .getByRole('option', { name: 'Nadia Ouedraogo', exact: true })
        .click();
    assert.match(await roster.nth(1).innerText(), /Nadia Ouedraogo/);
    assert.match(await roster.nth(2).innerText(), /Choose/);
    await p.getByRole('button', { name: 'Cancel', exact: true }).click();
    console.log(
        JSON.stringify({
            reviewerRoster:
                'manager suggestion, explicit missing manager/peer, exclusions and override',
            status: 'passed',
        }),
    );
    // Writes only to the isolated, seeded review database.
    if (process.env.REVIEW_WORKFLOW === '1') {
        assert.equal(process.env.APP_ENV, 'testing');
        assert.equal(process.env.DB_DATABASE, 'elcomware_freshcheck');
        assert.equal(base, 'http://127.0.0.1:18080');
        const stamp = Date.now();
        const year = 2100 + (stamp % 100);
        const title = 'QA review ' + stamp;
        await p.getByRole('button', { name: 'New annual review' }).click();
        const setup = p.locator('.str-review form');
        await setup.locator('button[aria-haspopup=listbox]').nth(2).click();
        await p
            .getByRole('option', { name: 'Nadia Ouedraogo', exact: true })
            .click();
        await setup.locator('input[name=name]').fill(title);
        await setup.locator('input[type=number]').first().fill(String(year));
        await setup
            .locator('input[maxlength="200"]')
            .first()
            .fill('QA objective one');
        await setup
            .locator('textarea[maxlength="1600"]')
            .first()
            .fill('Synthetic observation one');
        await p.getByRole('button', { name: 'Add objective' }).click();
        await setup
            .locator('input[maxlength="200"]')
            .nth(1)
            .fill('QA objective two');
        await setup
            .locator('textarea[maxlength="1600"]')
            .nth(1)
            .fill('Synthetic observation two');
        await p.getByRole('button', { name: 'Open review cycle' }).click();
        async function expectPhase(name) {
            await p.waitForFunction(
                (name) =>
                    document
                        .querySelector('.str-banner .suite-pill')
                        ?.textContent?.trim() === name,
                name,
            );
            if (out)
                await p.screenshot({
                    path: out + '/workflow-' + name + '.png',
                });
        }
        await expectPhase('Self');
        assert.ok(
            await p.getByText(title, { exact: false }).first().isVisible(),
        );
        const evidence = p.locator('form').filter({
            has: p.getByRole('button', {
                name: 'Attach evidence',
                exact: true,
            }),
        });
        await evidence.locator('button[aria-haspopup=listbox]').click();
        await p.getByRole('option', { name: 'QA objective two' }).click();
        await evidence
            .locator('textarea[name=note]')
            .fill('Synthetic supporting evidence ' + stamp);
        await evidence
            .getByRole('button', { name: 'Attach evidence', exact: true })
            .click();
        await p
            .getByText('Synthetic supporting evidence ' + stamp, {
                exact: false,
            })
            .first()
            .waitFor();
        await p.waitForFunction(() => {
            const b = document.querySelector(
                'form.rev-heading button[aria-haspopup=listbox]',
            );
            return b?.textContent?.includes('QA objective one');
        });
        for (const next of ['Peer', 'Manager', 'Moderation']) {
            const rating = p.locator('form').filter({
                has: p.getByRole('button', { name: 'Submit assessment' }),
            });
            for (let i = 0; i < 2; i++) {
                await rating
                    .locator('button[aria-haspopup=listbox]')
                    .nth(i)
                    .click();
                await p.getByRole('option', { name: /^3 ·/ }).click();
                await rating
                    .locator('textarea')
                    .nth(i)
                    .fill('Synthetic QA supporting observation.');
            }
            await rating
                .getByRole('button', { name: 'Submit assessment' })
                .click();
            await expectPhase(next);
        }
        const adjudication = p
            .locator('form')
            .filter({ has: p.getByRole('button', { name: 'Release result' }) });
        await adjudication.locator('button[aria-haspopup=listbox]').click();
        await p.getByRole('option', { name: /^3 ·/ }).click();
        await adjudication
            .locator('input[name=reference]')
            .fill('QA-EVIDENCE-' + stamp);
        await adjudication
            .locator('textarea[name=reason]')
            .fill('Synthetic QA moderation');
        await adjudication.locator('input[name=bonus]').fill('0');
        await adjudication.locator('input[name=leave]').fill('0');
        await adjudication
            .locator('textarea[name=next]')
            .fill('Synthetic support plan');
        await adjudication
            .locator('textarea[name=message]')
            .fill('Synthetic test result');
        await adjudication
            .getByRole('button', { name: 'Release result' })
            .click();
        await expectPhase('Released');
        await p
            .getByRole('button', { name: 'Record employee acknowledgement' })
            .click();
        await expectPhase('Acknowledged');
        console.log(
            JSON.stringify({
                workflow:
                    'created, evidence attached and reset, three assessments, moderation, release, acknowledgement',
                title,
                year,
                status: 'passed',
            }),
        );
    }
    await c.close();
} finally {
    await b.close();
}
