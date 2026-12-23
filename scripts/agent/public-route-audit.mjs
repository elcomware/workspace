// Public route coverage on a disposable seeded loopback server, no external requests or form submissions.
// LCP is local, unthrottled; capture before scrolling for screenshots.
import { chromium } from 'playwright-core';
import fs from 'node:fs';
import assert from 'node:assert/strict';
const base = new URL(process.env.BASE ?? 'http://127.0.0.1:8000').origin;
const out = process.env.AUDIT_OUT;
assert.ok(['127.0.0.1', 'localhost'].includes(new URL(base).hostname));
assert.ok(out && process.env.CHROME);
fs.mkdirSync(out, { recursive: true });
const paths = [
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
const b = await chromium.launch({
    executablePath: process.env.CHROME,
    headless: true,
});
try {
    for (const viewport of [
        { width: 1440, height: 900 },
        { width: 390, height: 844 },
    ]) {
        const c = await b.newContext({ viewport, reducedMotion: 'reduce' });
        await c.route('**/*', (r) =>
            new URL(r.request().url()).origin === base
                ? r.continue()
                : r.abort(),
        );
        await c.addInitScript(() => {
            window.__metrics = { lcp: 0, layoutShiftSum: 0, cls: 0 };
            let windowStart = 0,
                lastShift = 0,
                windowScore = 0;
            try {
                new PerformanceObserver((list) => {
                    for (const e of list.getEntries())
                        window.__metrics.lcp = e.startTime;
                }).observe({
                    type: 'largest-contentful-paint',
                    buffered: true,
                });
            } catch {}
            try {
                new PerformanceObserver((list) => {
                    for (const e of list.getEntries())
                        if (!e.hadRecentInput) {
                            window.__metrics.layoutShiftSum += e.value;
                            if (
                                lastShift &&
                                e.startTime - lastShift < 1000 &&
                                e.startTime - windowStart < 5000
                            ) {
                                windowScore += e.value;
                            } else {
                                windowStart = e.startTime;
                                windowScore = e.value;
                            }
                            lastShift = e.startTime;
                            window.__metrics.cls = Math.max(
                                window.__metrics.cls,
                                windowScore,
                            );
                        }
                }).observe({ type: 'layout-shift', buffered: true });
            } catch {}
        });
        const p = await c.newPage();
        let errors = [],
            failed = [];
        p.on('pageerror', (e) => errors.push(String(e).slice(0, 220)));
        p.on('response', (r) => {
            if (new URL(r.url()).origin === base && r.status() >= 400)
                failed.push({
                    status: r.status(),
                    path: new URL(r.url()).pathname,
                });
        });
        for (const lang of ['en', 'fr'])
            for (const path of paths) {
                errors = [];
                failed = [];
                const url =
                    base +
                    (lang === 'en' && !path
                        ? '/'
                        : '/' + lang + '/' + (path ? path + '/' : ''));
                try {
                    const r = await p.goto(url, {
                        waitUntil: 'domcontentloaded',
                        timeout: 15000,
                    });
                    await p
                        .waitForLoadState('networkidle', { timeout: 5000 })
                        .catch(() => {});
                    await p.waitForTimeout(250);
                    const metrics = await p.evaluate(() => ({
                        ...window.__metrics,
                        overflow:
                            document.documentElement.scrollWidth -
                            document.documentElement.clientWidth,
                        title: document.title,
                        main: !!document.querySelector('main'),
                        height: document.documentElement.scrollHeight,
                    }));
                    const imageCount = await p.locator('img').count();
                    // Make lazy-loaded media visible before final screenshot.
                    await p.evaluate(async () => {
                        const height = Math.min(
                            document.documentElement.scrollHeight,
                            12000,
                        );
                        for (let y = 0; y < height; y += window.innerHeight) {
                            window.scrollTo(0, y);
                            await new Promise((r) => setTimeout(r, 25));
                        }
                        window.scrollTo(0, 0);
                    });
                    await p.waitForTimeout(150);
                    const broken = await p.locator('img').evaluateAll((imgs) =>
                        imgs
                            .filter(
                                (i) =>
                                    i.complete &&
                                    i.naturalWidth === 0 &&
                                    !!i.getAttribute('src'),
                            )
                            .map((i) => {
                                try {
                                    return new URL(i.currentSrc || i.src)
                                        .pathname;
                                } catch {
                                    return 'invalid';
                                }
                            }),
                    );
                    const name =
                        lang +
                        '-' +
                        (path || 'home').replaceAll('/', '-') +
                        '-' +
                        viewport.width +
                        '.jpg';
                    await p.screenshot({
                        path: out + '/' + name,
                        type: 'jpeg',
                        quality: 58,
                        fullPage: true,
                        timeout: 12000,
                    });
                    console.log(
                        JSON.stringify({
                            lang,
                            path,
                            viewport: viewport.width,
                            status: r.status(),
                            ...metrics,
                            imageCount,
                            broken,
                            errors,
                            failed,
                            screenshot: name,
                        }),
                    );
                } catch (e) {
                    console.log(
                        JSON.stringify({
                            lang,
                            path,
                            viewport: viewport.width,
                            error: String(e).slice(0, 300),
                        }),
                    );
                }
            }
        await c.close();
    }
} finally {
    await b.close();
}
