import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
    isAllowedEditorVisit,
    matchesScope,
} from '../../Modules/Publishing/resources/js/Components/pages/page-draft-guard.ts';

const origin = 'https://qa.example.test';
const base = '/work/alpha/publishing';
const id = '12';
const visit = (method, uri, prefetch = false) => ({
    method,
    url: new URL(uri, origin),
    prefetch,
});
const allowed = (v, receipt = null) =>
    isAllowedEditorVisit(v, origin, base, id, receipt);

await test('allow only own exact save, publish and unpublish mutations', () => {
    for (const action of ['draft', 'publish', 'unpublish']) {
        assert.equal(
            allowed(visit('post', base + '/page-builder/pages/12/' + action)),
            true,
        );
    }
    for (const path of [
        base + '/page-builder/pages/13/draft',
        base + '/page-builder/pages/12/publish?unexpected=1',
        '/work/bravo/publishing/page-builder/pages/12/draft',
        'https://other.example.test' + base + '/page-builder/pages/12/draft',
        '/settings/language',
        '/logout',
    ])
        assert.equal(allowed(visit('post', path)), false);
    assert.equal(allowed(visit('get', '/dashboard')), false);
    assert.equal(allowed(visit('get', '/dashboard', true)), true);
});

await test('a confirmed departure covers only its matching real action', () => {
    const create = { kind: 'create' };
    const target = { kind: 'switch', page: '13' };
    assert.equal(
        allowed(visit('post', base + '/page-builder/pages'), create),
        true,
    );
    assert.equal(allowed(visit('post', base + '/page-builder/pages')), false);
    assert.equal(
        allowed(visit('post', base + '/page-builder/pages'), target),
        false,
    );
    assert.equal(
        allowed(visit('get', base + '?view=pages&page=13'), target),
        true,
    );
    assert.equal(
        allowed(visit('get', base + '?view=pages&page=14'), target),
        false,
    );
    assert.equal(
        allowed(visit('get', base + '?view=pages&page=13&extra=1'), target),
        false,
    );
    assert.equal(allowed(visit('get', base + '?view=menus'), target), false);
});

await test('volatile history draft scope must match user, organisation and page', () => {
    const scope = { user: '5', organization: 1, page: '12' };
    assert.equal(matchesScope(scope, { ...scope }), true);
    assert.equal(matchesScope(scope, { ...scope, user: '6' }), false);
    assert.equal(matchesScope(scope, { ...scope, organization: 2 }), false);
    assert.equal(matchesScope(scope, { ...scope, page: '13' }), false);
});
