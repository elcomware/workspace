import test from 'node:test';
import assert from 'node:assert/strict';
import { reconcileSavedPage } from '../../Modules/Publishing/resources/js/Components/pages/page-draft-guard.ts';

test('a successful save uses the returned canonical revision rather than falsely reporting a concurrent edit', () => {
    assert.deepEqual(reconcileSavedPage('new ', 'new ', 'new', String), {
        page: 'new',
        base: 'new',
    });
});

test('edits made while the save is in flight stay unsaved against the returned revision', () => {
    assert.deepEqual(reconcileSavedPage('new ', 'later', 'new', String), {
        page: 'later',
        base: 'new',
    });
});
