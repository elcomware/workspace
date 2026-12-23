/** Normal read-only scan of the exact review inventory in the isolated archive. */
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';

const base = new URL(process.env.APP_URL ?? '');
assert.equal(process.env.APP_ENV, 'testing');
assert.equal(base.origin, 'http://127.0.0.1:18115');
assert.match(
    process.env.DB_DATABASE ?? '',
    /^workspace_launch_qa_[a-f0-9]{8}$/,
);
assert.equal(process.env.MAIL_MAILER, 'array');

const manifest = JSON.parse(
    await readFile('deploy/production/content-review/manifest.json', 'utf8'),
);
const feed = await fetch(base.origin + '/api/public');
assert.equal(feed.status, 200);
assert.deepEqual((await feed.json()).entries, []);
const rows = [];
const plain = (html) =>
    html
        .replace(/<[^>]*>/g, '')
        .replace(/\s+/g, ' ')
        .trim();
for (const row of manifest.route_review) {
    for (const language of ['en', 'fr']) {
        const path = row[language];
        assert.ok(path.startsWith('/' + language + '/'));
        const url = new URL(path, base);
        assert.equal(url.origin, base.origin);
        const response = await fetch(url, { redirect: 'manual' });
        const html = await response.text();
        const heading = plain(
            html.match(/<h1\b[^>]*>([\s\S]*?)<\/h1>/i)?.[1] ?? '',
        );
        rows.push({
            path,
            language,
            status: response.status,
            serverRenderedMain: html.includes('<main'),
            canonical: html.includes('rel="canonical" href="' + url.href + '"'),
            heading,
        });
    }
}
assert.equal(rows.length, 60);
console.log(
    JSON.stringify(
        { reviewedRoutes: rows.length, emptyPublishedFeed: true, rows },
        null,
        2,
    ),
);
if (
    rows.some((r) => r.status !== 200 || !r.serverRenderedMain || !r.canonical)
) {
    process.exitCode = 1;
}
