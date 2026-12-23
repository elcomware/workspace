import assert from 'node:assert/strict';
import test from 'node:test';
import {
    briefAttribution,
    briefOfferSourceQuery,
} from '../../resources/js/pages/site/lib/briefAttribution.ts';

const origin = 'https://example.test';
const pair = new URLSearchParams({
    offers: 'starter-one',
    from_offer: 'starter-one',
    from_offer_lang: 'en',
    utm_source: 'newsletter',
    unrelated: 'ignored',
});

await test('Contact carries original source locale across locale switch', () => {
    assert.deepEqual(Object.fromEntries(briefOfferSourceQuery(pair)), {
        from_offer: 'starter-one',
        from_offer_lang: 'en',
    });
    for (const referrer of [origin + '/fr/contact/', '']) {
        assert.deepEqual(
            briefAttribution(pair, referrer, origin, ['starter-one']),
            {
                utmSource: 'newsletter',
                sourcePage: 'offers/starter-one',
                sourceLanguage: 'en',
            },
        );
    }
});

await test('actual offer referrer wins even if not selected', () => {
    assert.deepEqual(
        briefAttribution(pair, origin + '/fr/offers/other/', origin),
        {
            utmSource: 'newsletter',
            sourcePage: 'offers/other',
            sourceLanguage: 'fr',
        },
    );
});

await test('source carry is limited to resolved current selections and unambiguous hints', () => {
    assert.deepEqual(briefAttribution(pair, '', origin, []), {
        utmSource: 'newsletter',
    });
    const duplicate = new URLSearchParams(pair);
    duplicate.append('from_offer_lang', 'fr');
    assert.equal(briefOfferSourceQuery(duplicate).size, 0);
    const wrong = new URLSearchParams(pair);
    wrong.set('from_offer_lang', 'xx');
    assert.equal(briefOfferSourceQuery(wrong).size, 0);
    assert.deepEqual(
        briefAttribution(pair, origin + '/fr/resources/', origin, [
            'starter-one',
        ]),
        {
            utmSource: 'newsletter',
            sourcePage: 'resources',
        },
    );
    assert.deepEqual(
        briefAttribution(pair, 'https://other.test/contact/', origin, [
            'starter-one',
        ]),
        {
            utmSource: 'newsletter',
            referrerOrigin: 'https://other.test',
        },
    );
});
