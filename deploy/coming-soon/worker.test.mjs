import assert from 'node:assert/strict';
import { test } from 'node:test';
import worker from './worker.mjs';

const env = {
    ASSETS: {
        fetch: async (request) =>
            new Response('fixture', {
                status:
                    new URL(request.url).pathname === '/unknown' ? 404 : 200,
                headers: { 'Content-Type': 'text/html' },
            }),
    },
};
const run = (url, method = 'GET') =>
    worker.fetch(new Request(url, { method }), env);

await test('legacy paths temporarily redirect to sections in each language', async () => {
    const sections = {
        about: 'approach',
        services: 'services',
        'services/identity': 'identity',
        'services/technology': 'digital',
        'services/environment': 'spaces',
        contact: 'contact',
        privacy: 'privacy',
    };
    for (const lang of ['en', 'fr']) {
        for (const [path, anchor] of Object.entries(sections)) {
            for (const suffix of ['', '/']) {
                const response = await run(
                    `https://elcomware.com/${lang}/${path}${suffix}`,
                );
                assert.equal(response.status, 302);
                assert.equal(
                    response.headers.get('location'),
                    `https://elcomware.com/${lang === 'fr' ? 'fr/' : ''}#${anchor}`,
                );
            }
        }
    }
});

await test('canonical language, HTTP and www redirects', async () => {
    for (const [input, expected] of [
        ['http://www.elcomware.com/', 'https://elcomware.com/'],
        ['https://elcomware.com/en/', 'https://elcomware.com/'],
        ['https://elcomware.com/fr', 'https://elcomware.com/fr/'],
    ]) {
        const response = await run(input);
        assert.equal(response.status, 301);
        assert.equal(response.headers.get('location'), expected);
    }
});

await test('asset responses, unknown route and unsupported method', async () => {
    const unknown = await run('https://elcomware.com/unknown');
    assert.equal(unknown.status, 404);
    assert.equal(unknown.headers.get('x-robots-tag'), 'noindex');
    const post = await run('https://elcomware.com/', 'POST');
    assert.equal(post.status, 405);
    assert.equal(post.headers.get('allow'), 'GET, HEAD');
    const home = await run('https://elcomware.com/');
    assert.equal(home.status, 200);
    assert.match(
        home.headers.get('content-security-policy'),
        /script-src 'none'/,
    );
    assert.equal(
        home.headers.get('cache-control'),
        'public,max-age=0,must-revalidate',
    );
});
