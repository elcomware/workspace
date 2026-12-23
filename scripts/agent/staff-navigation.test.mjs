// Run with Node 24: node --test scripts/agent/staff-navigation.test.mjs
// Route adapters are stubbed; this tests the actual navigation model, not Laravel or the browser.
import assert from 'node:assert/strict';
import { registerHooks } from 'node:module';
import { test } from 'node:test';

const routes = {
    '@/lib/i18n': 'export {}',
    '@/routes': 'export const dashboard = {url: () => "/dashboard"}',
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
