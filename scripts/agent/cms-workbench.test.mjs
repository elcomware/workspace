import assert from 'node:assert/strict';
import { test } from 'node:test';
import { readFileSync } from 'node:fs';
import {
    CMS_LANGUAGES,
    cmsCopyComplete,
    cmsCompletionRatio,
    cmsLocaleStatus,
} from '../../resources/js/components/design-system/cms-locales.ts';

const empty = { title: '', summary: '', body: '' };
const full = { title: 'Title', summary: 'Summary', body: 'Body' };
const content = (en, fr) => ({
    en,
    fr,
    image: 'studio',
    service: 'identity',
    price: 0,
});
const read = (path) =>
    readFileSync(new URL('../../' + path, import.meta.url), 'utf8');

await test('supported authored languages and completion reflect real required fields', () => {
    assert.deepEqual(CMS_LANGUAGES, ['en', 'fr']);
    assert.equal(cmsCopyComplete({ ...full, body: '' }, 'home'), true);
    assert.equal(cmsCopyComplete({ ...full, body: '' }, 'article'), false);
    assert.equal(cmsCopyComplete(empty, 'service'), false);
    assert.equal(cmsCopyComplete(full, 'article'), true);
});

await test('publication status distinguishes live, unpublished edits and a missing translation', () => {
    const live = content(full, empty);
    assert.equal(cmsLocaleStatus(live, live, 'en'), 'published');
    assert.equal(cmsLocaleStatus(live, live, 'fr'), 'missing');
    assert.equal(cmsLocaleStatus(content(full, full), live, 'fr'), 'draft');
    assert.equal(
        cmsLocaleStatus(
            content({ ...full, title: 'Changed' }, empty),
            live,
            'en',
        ),
        'draft',
    );
    assert.equal(cmsLocaleStatus(content(full, empty), null, 'en'), 'draft');
});

await test('register uses scalable filter controls, pagination and no redundant tabs', () => {
    const source = read(
        'Modules/Publishing/resources/js/Components/cms/cms-register.tsx',
    );
    assert.doesNotMatch(source, /<TabList|role="tablist"/);
    assert.match(source, /<CmsLocalePicker/);
    assert.match(source, /visible = filtered\.slice\(/);
    assert.match(source, /const first = visible.length/);
    assert.match(source, /first \+ visible.length - 1/);
    assert.match(source, /t\(':first–:last of :total'/);
    assert.match(source, /total: format.number\(filtered.length\)/);
    assert.match(source, /typeChoices\.map/);
    assert.match(source, /<aside/);
});

await test('editor has connected real tabs, independent preview language, one set of actions', () => {
    const source = read('resources/js/components/design-system/CMS.tsx');
    assert.match(source, /const \[previewLang, setPreviewLang\]/);
    assert.match(source, /<TabList[\s\S]*?attached/);
    assert.match(source, /ew-tab-frame cms-wb-editor-frame/);
    assert.match(source, /premium && publishActions/);
    assert.match(source, /!premium && publishActions/);
});

await test('language summary reports a valid completion ratio only, separate from publication state', () => {
    assert.equal(cmsCompletionRatio({ completed: 0, total: 2 }, 2), 0);
    assert.equal(cmsCompletionRatio({ completed: 1, total: 2 }, 2), 0.5);
    assert.equal(cmsCompletionRatio({ completed: 2, total: 2 }, 2), 1);
    assert.equal(cmsCompletionRatio({ completed: 0, total: 0 }, 0), null);
    assert.equal(cmsCompletionRatio({ completed: 3, total: 2 }, 2), null);
    assert.equal(cmsCompletionRatio({ completed: 1, total: 2 }, 3), null);
    assert.equal(cmsCompletionRatio(undefined, 2), null);
    const picker = read(
        'resources/js/components/design-system/CmsLocalePicker.tsx',
    );
    assert.match(picker, /if \(!showSummary\) return picker/);
    assert.match(picker, /<meter/);
    assert.match(picker, /format.percent\(fraction\)/);
});
