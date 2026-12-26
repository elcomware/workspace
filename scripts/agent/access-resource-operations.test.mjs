import { test } from 'node:test';
import assert from 'node:assert/strict';
import { accessOperationColumns } from '../../resources/js/lib/access-resource-operations.ts';

await test('resource matrix includes every registered operation, including lifecycle and future actions', () => {
    const columns = accessOperationColumns([
        {
            operations: {
                view: {},
                suspend: {},
                resume: {},
                revoke: {},
                manage: {},
                '*': {},
            },
        },
        {
            operations: {
                view: {},
                request_reset: {},
                hold: {},
                release: {},
                reactivate: {},
                archive: {},
            },
        },
    ]);
    assert.deepEqual(
        columns.map(([key]) => key),
        [
            'view',
            'suspend',
            'resume',
            'reactivate',
            'request_reset',
            'hold',
            'release',
            'revoke',
            'archive',
            'manage',
            '*',
        ],
    );
    assert.equal(
        columns.find(([key]) => key === 'request_reset')[1],
        'Request reset',
    );
    assert.equal(columns.find(([key]) => key === 'archive')[1], 'archive');
    assert.deepEqual(accessOperationColumns([{ operations: { view: {} } }]), [
        ['view', 'View'],
    ]);
});
