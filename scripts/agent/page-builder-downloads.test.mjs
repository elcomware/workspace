import test from 'node:test';
import assert from 'node:assert/strict';
import {
    isPageDownloadAddress,
    libraryDownload,
} from '../../Modules/Publishing/resources/js/Components/pages/site-downloads.ts';

await test('the page builder accepts its own published document slots', () => {
    assert.equal(
        libraryDownload('/media/slot/site.download.letterhead-guide.fr')?.id,
        'letterhead-guide',
    );
    assert.equal(
        isPageDownloadAddress('/media/slot/site.download.letterhead.en'),
        true,
    );
});

await test('the page builder does not treat arbitrary or preview slots as downloadable documents', () => {
    for (const path of [
        '/media/slot/site.download.unknown.en',
        '/media/slot/site.download.letterhead.en.preview',
        '/media/slot/site.film.home.poster',
    ]) {
        assert.equal(isPageDownloadAddress(path), false);
    }
});
