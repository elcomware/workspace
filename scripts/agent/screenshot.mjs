// Screenshots of workspace pages in light and dark, at 1440, 1180 and 390 px, plus an index.html.
//
// One-time setup (does not change package.json):
//   npm install --no-save playwright-core@1.66.0
//
// Usage:
//   node scripts/agent/screenshot.mjs <output-folder> <name>=<path> [<name>=<path> ...]
// Example:
//   node scripts/agent/screenshot.mjs storage/agent-review/t01 \
//     entities=/work/elcomware-studio/access/entities \
//     rules=/work/elcomware-studio/jurisdictions
//
// Options (environment variables):
//   BASE=http://localhost:8000   LOGIN=staff|client   WIDTHS=1440,1180,390   WAIT=4000
import { chromium } from 'playwright-core';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';

const [out, ...pairs] = process.argv.slice(2);
if (!out || pairs.length === 0) {
    console.error(
        'Usage: node scripts/agent/screenshot.mjs <output-folder> <name>=<path> ...',
    );
    process.exit(1);
}

const base = process.env.BASE ?? 'http://localhost:8000';
const widths = (process.env.WIDTHS ?? '1440,1180,390').split(',').map(Number);
const wait = Number(process.env.WAIT ?? 4000);
const client = process.env.LOGIN === 'client';
const pages = pairs.map((p) => {
    const i = p.indexOf('=');
    return { name: p.slice(0, i), url: p.slice(i + 1) };
});

fs.mkdirSync(out, { recursive: true });
const browser = await chromium.launch({
    executablePath: path.join(
        os.homedir(),
        '.cache/ms-playwright/chromium-1254/chrome-linux64/chrome',
    ),
});

async function login(context) {
    const page = await context.newPage();
    await page.goto(base + (client ? '/portal' : '/login'), { timeout: 90000 });
    await page
        .waitForLoadState('networkidle', { timeout: 90000 })
        .catch(() => {});
    await page.fill(
        'input[name=email]',
        client ? 'client@lome-academy.example' : 'test@example.com',
    );
    await page.fill('input[name=password]', 'password');
    await page.click('button[type=submit]');
    await page
        .waitForURL(
            (u) => !u.pathname.startsWith('/login') && u.pathname !== '/portal',
            { timeout: 90000 },
        )
        .catch(() => {});
    await page.waitForTimeout(client ? 12000 : 3000);
    await page.close();
}

const shots = [];
for (const theme of ['light', 'dark']) {
    const context = await browser.newContext({ reducedMotion: 'reduce' });
    await context.addCookies([{ name: 'appearance', value: theme, url: base }]);
    await context.addInitScript(
        (t) => localStorage.setItem('appearance', t),
        theme,
    );
    await login(context);
    const page = await context.newPage();
    for (const width of widths) {
        await page.setViewportSize({ width, height: width < 600 ? 844 : 900 });
        for (const { name, url } of pages) {
            const file = `${name}-${width}-${theme}.png`;
            try {
                await page.goto(base + url, {
                    waitUntil: 'domcontentloaded',
                    timeout: 90000,
                });
                await page
                    .waitForLoadState('networkidle', { timeout: 60000 })
                    .catch(() => {});
                await page.waitForTimeout(wait);
                const overflow = await page.evaluate(
                    () =>
                        document.documentElement.scrollWidth -
                        document.documentElement.clientWidth,
                );
                await page.screenshot({
                    path: path.join(out, file),
                    fullPage: true,
                });
                shots.push({ name, width, theme, file, overflow });
                console.log(
                    `saved ${file}${overflow > 0 ? `  WARNING: page is ${overflow}px wider than the window` : ''}`,
                );
            } catch (error) {
                shots.push({
                    name,
                    width,
                    theme,
                    file: null,
                    error: String(error).slice(0, 200),
                });
                console.log(`FAILED ${file}: ${String(error).slice(0, 200)}`);
            }
        }
    }
    await context.close();
}
await browser.close();

const rows = shots
    .map(
        (s) =>
            `<figure><figcaption>${s.name} · ${s.width}px · ${s.theme}${s.overflow > 0 ? ' · <b>overflows</b>' : ''}${s.error ? ' · <b>failed</b>' : ''}</figcaption>${s.file ? `<a href="${s.file}"><img loading="lazy" src="${s.file}"></a>` : `<pre>${s.error}</pre>`}</figure>`,
    )
    .join('\n');
fs.writeFileSync(
    path.join(out, 'index.html'),
    `<!doctype html><meta charset="utf-8"><title>Screenshots</title><style>body{font:14px system-ui;margin:24px;background:#eee}main{display:grid;grid-template-columns:repeat(auto-fill,minmax(360px,1fr));gap:16px}figure{margin:0;background:#fff;padding:8px;border-radius:8px}img{width:100%}</style><main>${rows}</main>`,
);
console.log(`gallery: ${path.join(out, 'index.html')}`);
