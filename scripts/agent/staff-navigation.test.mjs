// Run with Node 24: node --test scripts/agent/staff-navigation.test.mjs
// Route adapters are stubbed; this tests the actual navigation model, not Laravel or the browser.
import assert from 'node:assert/strict';
import { registerHooks } from 'node:module';
import { test } from 'node:test';

const routes = {
    '@/lib/i18n': 'export {}',
    '@/routes':
        'export const dashboard = {url: (options) => "/dashboard" + (options?.query ? "?" + new URLSearchParams(options.query) : "")}',
    '@/routes/delivery/my-work':
        'export const calendar = {url: (org) => `/work/${org}/my-work/calendar`}',
    '@/routes/strategy/contributions':
        'export const index = {url: (org, options) => `/work/${org}/strategy/contributions` + (options?.query ? "?" + new URLSearchParams(options.query) : "")}',
    '@/routes/media': 'export const index = {url: () => "/media"}',
};
const hook = registerHooks({
    resolve(specifier, context, nextResolve) {
        if (
            context.parentURL?.endsWith('/staff-navigation.ts') &&
            Object.hasOwn(routes, specifier)
        ) {
            return {
                url:
                    'data:text/javascript,' +
                    encodeURIComponent(routes[specifier]),
                shortCircuit: true,
            };
        }
        if (
            context.parentURL?.endsWith('/staff-navigation.ts') &&
            specifier === './navigation-context'
        )
            return nextResolve('./navigation-context.ts', context);
        return nextResolve(specifier, context);
    },
});
const { staffNavigation } =
    await import('../../resources/js/components/workspace/staff-navigation.ts');
hook.deregister();

const org = { id: 1, name: 'QA', slug: 'qa', currency: 'XOF' };
const context = {
    organizations: [org],
    currentOrganization: org,
    permissions: [],
    role: 'Member',
    unread: 0,
    navigation: { canManagePeople: false, canAssignTasks: false },
};
const make = (workspace) =>
    staffNavigation((value) => value, workspace, '/dashboard');
const operations = (model) =>
    model.sections.find((section) => section.tone === 'operations');

await test('ordinary members never receive a dead Operations group', () => {
    const model = make(context);
    assert.equal(operations(model), undefined);
    assert.ok(model.sections.every((section) => section.links.length > 0));
});

await test('operations officers retain both distinct scoped peer destinations', () => {
    const model = make({
        ...context,
        navigation: { ...context.navigation, canViewProcessHealth: true },
    });
    assert.deepEqual(
        operations(model)?.links.map(({ key, href }) => ({ key, href })),
        [
            { key: 'procurement', href: '/work/qa/operations' },
            {
                key: 'process-health',
                href: '/work/qa/operations/process-health',
            },
        ],
    );
});

await test('an absent organisation does not surface an empty Operations group even with stale flags', () => {
    const model = make({
        ...context,
        organizations: [],
        currentOrganization: null,
        navigation: { ...context.navigation, canViewProcessHealth: true },
    });
    assert.equal(operations(model), undefined);
    assert.ok(model.sections.every((section) => section.links.length > 0));
});

await test('only exposes protected entity and country destinations to their own capability', () => {
    const keys = (workspace) =>
        make(workspace).sections.flatMap((section) =>
            section.links.map(({ key }) => key),
        );
    assert.ok(!keys(context).includes('legal-entities'));
    assert.ok(!keys(context).includes('country-rules'));
    const entitiesOnly = keys({
        ...context,
        navigation: { ...context.navigation, canManageEntities: true },
    });
    assert.ok(entitiesOnly.includes('legal-entities'));
    assert.ok(!entitiesOnly.includes('country-rules'));
    const financeOnly = keys({
        ...context,
        navigation: { ...context.navigation, canReadFinance: true },
    });
    assert.ok(!financeOnly.includes('legal-entities'));
    assert.ok(financeOnly.includes('country-rules'));
    const owner = keys({
        ...context,
        navigation: {
            ...context.navigation,
            canManageEntities: true,
            canReadFinance: true,
        },
    });
    assert.ok(owner.includes('legal-entities'));
    assert.ok(owner.includes('country-rules'));
    const none = keys({
        ...context,
        organizations: [],
        currentOrganization: null,
        navigation: {
            ...context.navigation,
            canManageEntities: true,
            canReadFinance: true,
        },
    });
    assert.ok(!none.includes('legal-entities'));
    assert.ok(!none.includes('country-rules'));
});

await test('My Work personal destinations are separate from oversight and preserve the selected organisation', () => {
    const model = make(context);
    const group = model.sections.find(
        (section) => section.landing?.key === 'mine',
    );
    assert.equal(group.landing.href, '/dashboard?view=mine&organization=qa');
    assert.deepEqual(
        group.links.map(({ key, href }) => ({ key, href })),
        [
            {
                key: 'my-tasks',
                href: '/dashboard?view=mine&organization=qa&work_tab=personal',
            },
            { key: 'my-calendar', href: '/work/qa/my-work/calendar' },
            {
                key: 'my-objectives',
                href: '/work/qa/strategy/contributions?view=mine&source=my-work',
            },
        ],
    );
    assert.equal(
        model.sections
            .flatMap((section) => section.links)
            .some((item) => item.key === 'contributions'),
        false,
    );
    const overseer = make({
        ...context,
        navigation: { ...context.navigation, canOverseeContributions: true },
    });
    assert.equal(
        overseer.sections
            .flatMap((section) => section.links)
            .find((item) => item.key === 'contributions')?.href,
        '/work/qa/strategy/contributions?view=all',
    );
});

await test('role assignment navigation is independent from role definitions and individual grants', () => {
    const keys = (model) =>
        model.sections.flatMap((section) =>
            section.links.map((link) => link.key),
        );
    assert.ok(!keys(make(context)).includes('access-role-assignments'));
    const model = make({
        ...context,
        navigation: { ...context.navigation, canViewRoleAssignments: true },
    });
    assert.ok(keys(model).includes('access-role-assignments'));
    assert.ok(!keys(model).includes('access-roles'));
    assert.ok(!keys(model).includes('access-individual-grants'));
});

await test('staff account navigation is separately gated from roles, assignments and individual grants', () => {
    const keys = (model) =>
        model.sections.flatMap((section) =>
            section.links.map((link) => link.key),
        );
    assert.ok(!keys(make(context)).includes('access-staff-accounts'));
    const model = make({
        ...context,
        navigation: { ...context.navigation, canViewStaffAccounts: true },
    });
    assert.ok(keys(model).includes('access-staff-accounts'));
    assert.ok(!keys(model).includes('access-roles'));
    assert.ok(!keys(model).includes('access-role-assignments'));
    assert.ok(!keys(model).includes('access-individual-grants'));
});

await test('staff invitation navigation is separate from account and role permissions', () => {
    const keys = (model) =>
        model.sections.flatMap((section) =>
            section.links.map((link) => link.key),
        );
    assert.ok(!keys(make(context)).includes('access-staff-invitations'));
    const model = make({
        ...context,
        navigation: { ...context.navigation, canViewStaffInvitations: true },
    });
    assert.ok(keys(model).includes('access-staff-invitations'));
    assert.ok(!keys(model).includes('access-staff-accounts'));
    assert.ok(!keys(model).includes('access-roles'));
});

await test('client account navigation is independent of staff account and invitation controls', () => {
    const model = make({
        ...context,
        navigation: { ...context.navigation, canViewClientAccounts: true },
    });
    const links = model.sections.flatMap((section) => section.links);
    assert.ok(
        links.some(
            (link) =>
                link.key === 'access-client-accounts' &&
                link.href === '/work/qa/access/client-accounts',
        ),
    );
    assert.ok(
        !links.some(
            (link) =>
                link.key === 'access-staff-accounts' ||
                link.key === 'access-staff-invitations',
        ),
    );
});

await test('client invitation navigation is independently permission gated', () => {
    const model = make({
        ...context,
        navigation: { ...context.navigation, canViewClientInvitations: true },
    });
    const links = model.sections.flatMap((section) => section.links);
    assert.ok(
        links.some(
            (link) =>
                link.key === 'access-client-invitations' &&
                link.href === '/work/qa/access/client-invitations',
        ),
    );
    assert.ok(
        !links.some(
            (link) =>
                link.key === 'access-client-accounts' ||
                link.key === 'access-staff-invitations',
        ),
    );
});

await test('Sales navigation contains only explicitly granted resource destinations', () => {
    const sales = (model) =>
        model.sections.find((section) => section.tone === 'sales');
    assert.equal(sales(make(context)), undefined);
    for (const [flag, key] of [
        ['canViewSalesPipeline', 'crm'],
        ['canViewSalesContacts', 'contacts'],
        ['canViewSalesProposals', 'proposals'],
        ['canViewSalesOrders', 'orders'],
    ]) {
        const model = make({
            ...context,
            navigation: { ...context.navigation, [flag]: true },
        });
        assert.deepEqual(
            sales(model)?.links.map((link) => link.key),
            [key],
        );
    }
});

await test('Document Studio only appears with explicit document read capability', () => {
    const links = (workspace) =>
        make(workspace).sections.flatMap((section) => section.links);
    assert.ok(!links(context).some((link) => link.key === 'studio'));
    const permitted = links({
        ...context,
        navigation: { ...context.navigation, canViewDocuments: true },
    });
    assert.equal(
        permitted.find((link) => link.key === 'studio')?.href,
        '/work/qa/documents',
    );
});

await test('communications navigation and unread alert use the relevant view capabilities', () => {
    const links = (workspace) =>
        make(workspace).sections.flatMap((section) => section.links);
    assert.ok(!links(context).some((link) => link.key === 'inbox'));
    assert.equal(make(context).alert, undefined);
    const mail = {
        ...context,
        navigation: { ...context.navigation, canViewCommunications: true },
    };
    assert.ok(links(mail).some((link) => link.key === 'inbox'));
    assert.equal(make(mail).alert, undefined);
    const conversations = {
        ...mail,
        navigation: { ...mail.navigation, canViewConversations: true },
    };
    assert.ok(make(conversations).alert);
});
