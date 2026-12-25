import { readFileSync } from 'node:fs';
import assert from 'node:assert/strict';
import { test } from 'node:test';

const read = (name) =>
    readFileSync(
        new URL(
            '../../Modules/Media/resources/js/Components/media/' +
                name +
                '.tsx',
            import.meta.url,
        ),
        'utf8',
    );

await test('media grid retains real server data, page total, and stale request cancellation', () => {
    const workspace = read('MediaWorkspace');
    assert.match(workspace, /gridRequest.current\?\.abort\(\)/);
    assert.match(workspace, /if \(!append\) setTotalCount\(d.total\)/);
    assert.match(workspace, /params.set\('cursor'/);
    assert.match(workspace, /item\.width_px\s*&&\s*item\.height_px/);
    assert.match(workspace, /<DataTable<TableRow>/);
    assert.match(workspace, /className="ml-basic-filters"/);
    assert.match(workspace, /<SplitPane/);
});

await test('selected inspector attaches the shared tabs and keeps all six real states', () => {
    const inspector = read('MediaInspector');
    assert.match(inspector, /<TabList\s+attached/);
    assert.match(inspector, /role="tabpanel"/);
    assert.match(inspector, /payload\?\.id === itemId/);
    for (const tab of [
        'preview',
        'details',
        'versions',
        'usage',
        'permissions',
        'history',
    ]) {
        assert.match(inspector, new RegExp("tab === '" + tab + "'"));
    }
    assert.match(inspector, /data\.stored_at\.object_key/);
    assert.match(inspector, /data\.stored_at\.width_px/);
    assert.match(inspector, /data\.download_url/);
});

await test('gallery badges still use lazy real renditions without original downloads', () => {
    const thumb = read('LazyThumb');
    assert.match(thumb, /item\.thumbs\['320'\]/);
    assert.match(thumb, /srcSet=\{srcSet \|\| undefined\}/);
    assert.match(thumb, /loading="lazy"/);
    assert.match(thumb, /ml-thumb-format/);
    assert.doesNotMatch(thumb, /item\.download_url/);
});
