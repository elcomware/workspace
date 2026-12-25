import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
const read = (path) =>
    readFileSync(new URL('../../' + path, import.meta.url), 'utf8');
await test('My Work owns the distinct task, calendar and personal objective destinations', () => {
    const nav = read('resources/js/components/workspace/staff-navigation.ts');
    const shell = read('resources/js/components/workspace/workspace-shell.tsx');
    assert.match(nav, /name: t\('My work'\)[^]*?landing:[^]*?key: 'mine'/);
    assert.match(nav, /key: 'my-tasks'[^]*?work_tab: 'personal'/);
    assert.match(nav, /key: 'my-calendar'[^]*?calendar\.url\(org\)/);
    assert.match(
        nav,
        /key: 'my-objectives'[^]*?view: 'mine', source: 'my-work'/,
    );
    assert.match(
        nav,
        /canOverseeContributions[^]*?key: 'contributions'[^]*?view: 'all'/,
    );
    assert.match(
        shell,
        /landing[^]*?ws-group-disclosure[^]*?aria-expanded=\{visible\}/,
    );
    assert.match(shell, /landing[^]*?aria-current=/);
});
await test('shared shell renders meaningful scoped context, never external browser history', () => {
    const shell = read('resources/js/components/workspace/workspace-shell.tsx');
    assert.match(shell, /buildWorkspaceTrail/);
    assert.match(shell, /aria-label=\{t\('Breadcrumbs'\)\}/);
    assert.match(shell, /aria-current="page"/);
    assert.doesNotMatch(shell, /history\.(back|go)\(/);
});
await test('dashboard selects the authorised requested My Work organisation before sharing nav permissions', () => {
    const middleware = read('app/Http/Middleware/HandleInertiaRequests.php');
    assert.match(
        middleware,
        /routeIs\('dashboard'\)[^]*?query\('view'\) === 'mine'[^]*?authorizedOrganizations->firstWhere\('slug'/,
    );
    assert.match(middleware, /'canOverseeContributions' => fn/);
});

await test('route identity keeps child views distinct, independently of filters', async () => {
    const { locateWorkspaceHref } =
        await import('../../resources/js/components/workspace/navigation-context.ts');
    assert.deepEqual(locateWorkspaceHref('/dashboard?view=mine'), {
        path: '/dashboard',
        view: 'mine',
    });
    assert.deepEqual(
        locateWorkspaceHref(
            '/dashboard?view=mine&organization=studio&work_tab=assigned&work_page=2',
        ),
        { path: '/dashboard', view: 'mine-tasks' },
    );
    assert.deepEqual(
        locateWorkspaceHref(
            '/work/studio/my-work/calendar?view=agenda&anchor=2027-01-01',
        ),
        { path: '/work/studio/my-work/calendar', view: 'calendar' },
    );
    assert.deepEqual(
        locateWorkspaceHref(
            '/work/studio/strategy/contributions?view=all&source=my-work',
        ),
        { path: '/work/studio/strategy/contributions', view: 'my-work' },
    );
    assert.deepEqual(
        locateWorkspaceHref('/work/studio/strategy/contributions?view=queue'),
        { path: '/work/studio/strategy/contributions', view: 'contributions' },
    );
    assert.deepEqual(
        locateWorkspaceHref(
            '/work/studio/finance?section=reports&view=balance',
        ),
        { path: '/work/studio/finance', view: 'reports' },
    );
});

await test('return preserves only validated filters on the exact known parent and falls back safely', async () => {
    const { scopedReturnHref, safeWorkspaceHref, buildWorkspaceTrail } =
        await import('../../resources/js/components/workspace/navigation-context.ts');
    const parent = '/work/studio/strategy?plan=2';
    const allowed = {
        year: (v) => /^20\d{2}$/.test(v),
        page: (v) => /^\d+$/.test(v),
        search: (v) => v.length <= 30,
    };
    assert.equal(
        scopedReturnHref(
            parent,
            '/work/studio/strategy?plan=99&year=2027&page=3&search=annual+plan&extra=removed',
            allowed,
        ),
        '/work/studio/strategy?plan=2&year=2027&page=3&search=annual+plan',
    );
    assert.equal(
        scopedReturnHref(parent, '/work/other/strategy?year=2027', allowed),
        parent,
    );
    assert.equal(
        scopedReturnHref(
            parent,
            'https://example.com/work/studio/strategy?year=2027',
            allowed,
        ),
        parent,
    );
    assert.equal(
        scopedReturnHref(
            parent,
            '/work/studio/strategy?year=2027&year=2028&page=invalid',
            allowed,
        ),
        parent,
    );
    assert.equal(
        scopedReturnHref('//example.com', undefined, allowed),
        undefined,
    );
    assert.equal(
        safeWorkspaceHref('/dashboard?view=mine&organization=other', 'studio'),
        undefined,
    );
    assert.equal(
        safeWorkspaceHref('/work/other/strategy', 'studio'),
        undefined,
    );
    assert.equal(
        safeWorkspaceHref('/work/studio/strategy?plan=2', 'studio'),
        parent,
    );
    assert.deepEqual(
        buildWorkspaceTrail(
            { title: 'Workspace', href: '/dashboard' },
            'Calendar',
            {
                title: 'My work',
                href: '/dashboard?view=mine&organization=studio',
            },
            [{ title: 'Wrong placeholder', href: '#' }],
            'studio',
        ),
        [
            { title: 'Workspace', href: '/dashboard' },
            {
                title: 'My work',
                href: '/dashboard?view=mine&organization=studio',
            },
            { title: 'Calendar', href: undefined },
        ],
    );
    assert.deepEqual(
        buildWorkspaceTrail(
            { title: 'Workspace', href: '/dashboard' },
            'Strategy',
            undefined,
            [
                { title: 'Strategy', href: parent },
                { title: 'B4W company scorecard' },
            ],
            'studio',
        ),
        [
            { title: 'Workspace', href: '/dashboard' },
            { title: 'Strategy', href: parent },
            { title: 'B4W company scorecard', href: undefined },
        ],
    );
});
