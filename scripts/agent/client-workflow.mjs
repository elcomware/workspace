import assert from 'node:assert/strict';
import { readFile, mkdir } from 'node:fs/promises';
import { chromium } from 'playwright-core';
const base = new URL(process.env.BASE ?? 'http://127.0.0.1:18080').origin;
assert.equal(base, 'http://127.0.0.1:18080');
assert.equal(process.env.APP_ENV, 'testing');
assert.equal(process.env.DB_DATABASE, 'elcomware_freshcheck');
assert.equal(process.env.QA_PORTAL_WORKFLOW, '1');
assert.ok(process.env.QA_PORTAL_PASSWORD?.length >= 16);
assert.ok(process.env.CHROME);
const fixture = JSON.parse(await readFile(process.env.PORTAL_FIXTURE, 'utf8'));
assert.match(fixture.slug, /^portal-qa-[a-f0-9]{10}$/);
const project =
    base + '/portal/' + fixture.slug + '/projects/' + fixture.project;
const other = base + '/portal/' + fixture.slug + '/projects/' + fixture.other;
const out = process.env.SHOTS;
if (out) await mkdir(out, { recursive: true });
const b = await chromium.launch({
    executablePath: process.env.CHROME,
    headless: true,
});
async function session(email, width) {
    const c = await b.newContext({
        viewport: { width, height: 900 },
        acceptDownloads: true,
    });
    await c.route('**/*', (r) =>
        new URL(r.request().url()).origin === base ? r.continue() : r.abort(),
    );
    const p = await c.newPage();
    p.setDefaultTimeout(10000);
    await p.goto(base + '/login', { waitUntil: 'networkidle' });
    await p.locator('input[name=email]').fill(email);
    await p
        .locator('input[name=password]')
        .fill(process.env.QA_PORTAL_PASSWORD);
    await p.locator('button[type=submit]').click();
    await p.waitForURL((u) => u.pathname !== '/login');
    return { c, p };
}
async function shot(p, name) {
    assert.ok(
        await p.evaluate(
            () => document.documentElement.scrollWidth <= innerWidth,
        ),
        name + ' overflow',
    );
    if (out) await p.screenshot({ path: out + '/' + name + '.png' });
}
try {
    const { c, p } = await session(fixture.approver, 1440);
    await p.goto(base + '/portal', { waitUntil: 'networkidle' });
    await p
        .getByRole('link', { name: /QA Website Redesign/ })
        .first()
        .waitFor();
    await shot(p, 'en-home');
    if (process.env.EXPECT_FRENCH_HOME === '1') {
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
            const choice = p.locator('.ws-account button[lang="' + lang + '"]');
            if ((await choice.getAttribute('aria-pressed')) !== 'true')
                await choice.click();
            await closeMenu();
            await p
                .getByRole('heading', {
                    name: lang === 'fr' ? 'Priorités' : 'Priorities',
                    exact: true,
                })
                .waitFor();
            await p
                .locator(
                    '.client-home .db-actions button[aria-haspopup=listbox]',
                )
                .click();
            await p
                .getByRole('option', { name: 'QA Empty Project', exact: true })
                .click();
            const review = p
                .locator('.client-home .vz-kpi')
                .filter({ hasText: lang === 'fr' ? 'À revoir' : 'For review' });
            assert.equal(
                await review.getAttribute('href'),
                new URL(project).pathname + '?view=files&filter=pending',
            );
            await p
                .locator(
                    '.client-home .db-actions button[aria-haspopup=listbox]',
                )
                .click();
            await p
                .getByRole('option', {
                    name: 'QA Website Redesign',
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
                    await shot(p, 'home-' + lang + '-' + theme + '-' + width);
                    if (width === 390) {
                        await p.locator('.dbx-mode button').nth(1).click();
                        await p
                            .getByRole('heading', {
                                name:
                                    lang === 'fr' ? 'Vos accès' : 'Your access',
                                exact: true,
                            })
                            .waitFor();
                        await shot(
                            p,
                            'home-' +
                                lang +
                                '-' +
                                theme +
                                '-' +
                                width +
                                '-project',
                        );
                        await p.locator('.dbx-mode button').first().click();
                    }
                    console.log(
                        JSON.stringify({
                            portalHome: lang,
                            theme,
                            width,
                            status: 'passed',
                        }),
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
    }

    await p
        .getByRole('link', { name: /QA Website Redesign/ })
        .first()
        .click();
    await p.waitForURL((u) => u.href.startsWith(project));
    await p.goto(project, { waitUntil: 'networkidle' });
    await shot(p, 'en-project');
    assert.equal((await p.request.get(other)).status(), 403);
    await p.goto(project + '?view=files&open=' + fixture.approved_version, {
        waitUntil: 'networkidle',
    });
    await p
        .getByRole('heading', { name: /^QA Homepage Proof · version/ })
        .waitFor();
    const href = await p
        .getByRole('link', { name: 'Open file' })
        .getAttribute('href');
    assert.ok(href);
    const download = await p.request.get(new URL(href, base).href);
    assert.equal(download.status(), 200);
    assert.match(
        await download.text(),
        /Synthetic client deliverable QA Homepage Proof/,
    );
    await p.getByRole('button', { name: 'Approve', exact: true }).click();
    await p.locator('textarea[name=comment]').fill('QA browser approval');
    await p.getByRole('button', { name: 'Confirm approval' }).click();
    await p.locator('.cp-status').filter({ hasText: 'Approved' }).waitFor();
    await shot(p, 'en-approval');
    await p.goto(project + '?view=files&open=' + fixture.change_version, {
        waitUntil: 'networkidle',
    });
    await p
        .getByRole('button', { name: 'Request changes', exact: true })
        .click();
    await p
        .locator('textarea[name=comment]')
        .fill('QA browser request changes');
    await p.getByRole('button', { name: 'Send change request' }).click();
    await p
        .getByText('QA browser request changes', { exact: false })
        .first()
        .waitFor();
    await shot(p, 'en-change-request');
    await p.goto(project + '?view=messages', { waitUntil: 'networkidle' });
    await p.getByText('QA visible team note', { exact: true }).waitFor();
    assert.equal(
        await p.getByText('QA INTERNAL NOT VISIBLE', { exact: true }).count(),
        0,
    );
    await p.locator('textarea[name=body]').fill('QA browser client message');
    await p.getByRole('button', { name: 'Send', exact: true }).click();
    await p.getByText('QA browser client message', { exact: true }).waitFor();
    await shot(p, 'en-message');
    await p.goto(project + '?view=support&open=new', {
        waitUntil: 'networkidle',
    });
    await p.locator('input[name=subject]').fill('QA browser support request');
    await p
        .locator('textarea[name=details]')
        .fill('QA browser synthetic details');
    await p.getByRole('button', { name: 'Submit request' }).click();
    await p
        .getByText('QA browser support request', { exact: true })
        .first()
        .waitFor();
    const ticket = p
        .locator('a.client-choice')
        .filter({ hasText: 'QA browser support request' });
    await ticket.click();
    await p.locator('.st-composer textarea').fill('QA browser support reply');
    await p
        .locator('.st-composer')
        .getByRole('button', { name: 'Send', exact: true })
        .click();
    await p.getByText('QA browser support reply', { exact: true }).waitFor();
    await shot(p, 'en-support');
    await p.goto(project + '?view=invoices', { waitUntil: 'networkidle' });
    await shot(p, 'en-invoices');
    await c.close();
    const view = await session(fixture.reviewer, 390);
    const q = view.p;
    await q.goto(base + '/portal', { waitUntil: 'networkidle' });
    await shot(q, 'fr-home');
    const localized =
        (await q
            .getByRole('heading', { name: 'Priorités', exact: true })
            .count()) > 0;
    console.log(JSON.stringify({ frenchHomeLocalized: localized }));
    if (process.env.EXPECT_FRENCH_HOME === '1') assert.ok(localized);
    await q.goto(project + '?view=files&open=' + fixture.change_version, {
        waitUntil: 'networkidle',
    });
    assert.equal(
        await q.getByRole('button', { name: /^(Approve|Approuver)$/ }).count(),
        0,
    );
    assert.equal(
        await q
            .getByRole('button', {
                name: 'Demander des modifications',
                exact: true,
            })
            .count(),
        0,
    );
    await q.locator('textarea[name=body]').fill('QA French reviewer comment');
    await q.getByRole('button', { name: 'Envoyer', exact: true }).click();
    await q.getByText('QA French reviewer comment', { exact: true }).waitFor();
    await q.getByText('Commentaire ajouté', { exact: true }).waitFor();
    await shot(q, 'fr-reviewer-files');
    await q.goto(project + '?view=support', { waitUntil: 'networkidle' });
    assert.equal(
        await q
            .getByText('QA browser support request', { exact: true })
            .count(),
        0,
    );
    await shot(q, 'fr-reviewer-support');
    await view.c.close();
    console.log(
        JSON.stringify({
            workflow:
                'approval, change request, protected file download, client message, support creation/reply, cross-project and sibling grant denial',
            status: 'passed',
        }),
    );
} finally {
    await b.close();
}
