import assert from 'node:assert/strict';
import test from 'node:test';
import {
    filterCatalogue,
    categoryCount,
} from '../../resources/js/pages/site/lib/public-catalogue.ts';

const items = [
    {
        id: 'one',
        title: 'Écriture digitale',
        summary: 'Guide pratique',
        service: 'technology',
        price: null,
        image: null,
        category: 'books-guides',
        icon: 'book',
    },
    {
        id: 'two',
        title: 'Websites',
        summary: 'A service package',
        service: 'technology',
        price: 500,
        image: null,
        category: null,
        icon: 'monitor',
    },
];
await test('only explicit product metadata determines category membership', () => {
    assert.equal(categoryCount(items, 'all'), 2);
    assert.equal(categoryCount(items, 'software'), 0);
    assert.deepEqual(
        filterCatalogue(items, 'service', '').map((x) => x.id),
        ['two'],
    );
    assert.deepEqual(
        filterCatalogue(items, 'books-guides', 'ecriture pratique').map(
            (x) => x.id,
        ),
        ['one'],
    );
    assert.equal(filterCatalogue(items, 'training', '').length, 0);
});

await test('price availability distinguishes a missing price from a published starting fee', () => {
    assert.deepEqual(
        filterCatalogue(items, 'all', '', 'priced').map((x) => x.id),
        ['two'],
    );
    assert.deepEqual(
        filterCatalogue(items, 'all', '', 'quote').map((x) => x.id),
        ['one'],
    );
});
