// Read-only metadata acceptance on a seeded, loopback site with production SSR.
import assert from 'node:assert/strict';

const base = new URL(process.env.BASE ?? 'http://127.0.0.1:8000');
assert.ok(['127.0.0.1', 'localhost'].includes(base.hostname));
const routes = [
    '',
    'services',
    'work',
    'insights',
    'about',
    'products',
    'sectors',
    'privacy',
    'concepts',
    'concepts/studio',
    'concepts/work',
    'concepts/institution',
    'pricing',
    'resources',
    'discover',
    'develop',
    'deploy',
    'letterhead',
    'contact',
    'careers',
    'services/identity',
    'services/technology',
    'services/environment',
    'work/school',
    'work/library',
    'work/ngo',
    'work/reception',
    'insights/brand-guide',
    'insights/handoffs',
    'insights/shared-desk',
];
let failures = 0;
for (const lang of ['en', 'fr']) {
    const titles = new Set();
    const descriptions = new Set();
    for (const route of routes) {
        try {
            const url = new URL(
                lang === 'en' && !route
                    ? '/'
                    : '/' + lang + '/' + (route ? route + '/' : ''),
                base,
            );
            const response = await fetch(url, {
                signal: AbortSignal.timeout(15000),
                redirect: 'error',
            });
            assert.equal(response.status, 200);
            const html = await response.text();
            const title = html.match(
                /<title(?:\s[^>]*)?>([^<]*)<\/title>/i,
            )?.[1];
            const meta = html.match(
                /<meta\b[^>]*\bname="description"[^>]*>/i,
            )?.[0];
            const description = meta?.match(/\bcontent="([^"]*)"/i)?.[1];
            assert.ok(
                title && title.includes('Elcomware'),
                'Missing branded SSR title',
            );
            assert.doesNotMatch(
                title,
                /Laravel|Page not found|Page introuvable/,
            );
            assert.ok(!titles.has(title), 'Duplicate route title');
            titles.add(title);
            assert.ok(
                description && description.length > 40,
                'Missing specific SSR description',
            );
            assert.ok(
                !descriptions.has(description),
                'Duplicate route description',
            );
            descriptions.add(description);
            console.log(lang, route || 'home', 'PASS');
        } catch (e) {
            failures++;
            console.log(lang, route || 'home', 'FAIL', String(e));
        }
    }
}
process.exitCode = failures ? 1 : 0;
