/** Temporary public Elcomware landing page; no workspace or private data. */
const assets = JSON.parse('__HOLDING_ASSETS__');
const site = {
    en: {
        eyebrow: 'Design · Technology · Workspaces',
        title: 'Helping people',
        emphasis: 'work better.',
        intro: 'We develop customised solutions that make everyday work clearer, simpler and more effective.',
        notice: 'Our full website is taking shape.',
        contact: 'Start a conversation',
        practice: 'What we do',
        areas: [
            [
                '01',
                'Brand & identity',
                'Build a recognisable, lasting identity.',
            ],
            [
                '02',
                'Software & workflows',
                'Make digital tools fit the work you do.',
            ],
            [
                '03',
                'Workspaces & ergonomics',
                'Create environments that support people.',
            ],
        ],
        footer: 'Lomé, Togo · Working across borders',
        description:
            'Elcomware builds customised brand, software and workspace solutions that help people work better.',
        other: 'Français',
        otherPath: '/fr/',
    },
    fr: {
        eyebrow: 'Design · Technologie · Espaces de travail',
        title: 'Concevoir pour mieux',
        emphasis: 'travailler.',
        intro: 'Nous créons des solutions sur mesure pour rendre le travail quotidien plus simple, clair et efficace.',
        notice: 'Notre site complet prend forme.',
        contact: 'Parlons de votre projet',
        practice: 'Nos savoir-faire',
        areas: [
            [
                '01',
                'Identité & communication',
                'Une identité reconnaissable et durable.',
            ],
            [
                '02',
                'Logiciels & processus',
                'Des outils numériques adaptés à votre travail.',
            ],
            [
                '03',
                'Espaces & ergonomie',
                'Des environnements qui soutiennent les équipes.',
            ],
        ],
        footer: 'Lomé, Togo · Au-delà des frontières',
        description:
            'Elcomware crée des solutions sur mesure en identité, logiciels et espaces de travail pour mieux travailler.',
        other: 'English',
        otherPath: '/',
    },
};

const css = `
@font-face{font-family:Manrope;src:url('/assets/manrope.woff2') format('woff2');font-weight:200 800;font-display:swap}
@font-face{font-family:Newsreader;src:url('/assets/newsreader.woff2') format('woff2');font-weight:200 800;font-display:swap}
:root{color-scheme:light;--cream:#f4f0e7;--ink:#242b2b;--muted:#62635d;--gold:#b78d45;--line:#d8d1c5;--night:#20262c}
*{box-sizing:border-box}html{scroll-behavior:smooth}body{margin:0;background:var(--cream);color:var(--ink);font-family:Manrope,Arial,sans-serif;min-height:100vh;display:flex;flex-direction:column}
a{color:inherit}a:focus-visible{outline:3px solid var(--gold);outline-offset:5px}header,main,footer{width:min(1180px,calc(100% - 112px));margin-inline:auto}
header{display:flex;justify-content:space-between;align-items:center;padding:26px 0;border-bottom:1px solid var(--line)}
.logo{display:block;width:204px;max-width:100%;height:auto}.language{font-size:13px;font-weight:700;text-decoration:none;border-bottom:1px solid var(--gold);padding:4px 1px}
main{flex:1;display:flex;flex-direction:column;justify-content:center;padding:52px 0 36px}
.hero{display:grid;grid-template-columns:minmax(0,1.25fr) minmax(300px,.75fr);align-items:stretch;gap:58px}
.intro{padding:30px 0;display:flex;flex-direction:column;align-items:flex-start;justify-content:center}
.kicker{font-size:11px;font-weight:800;letter-spacing:.12em;text-transform:uppercase;color:#765722;display:flex;align-items:center;gap:10px;margin:0 0 22px}
.kicker:before{content:'';width:24px;height:1px;background:var(--gold)}
h1{font-family:Manrope,Arial,sans-serif;font-size:clamp(42px,5.4vw,75px);font-weight:650;line-height:1.02;letter-spacing:-.065em;margin:0;max-width:760px}
h1 em{font-family:Newsreader,Georgia,serif;font-weight:500;font-style:italic;letter-spacing:-.03em;color:#947033;display:block;margin-top:5px}
.lede{font-size:clamp(15px,1.4vw,19px);line-height:1.65;color:var(--muted);max-width:520px;margin:24px 0}
.action{background:#252d2c;color:#fff;font-size:13px;font-weight:700;text-decoration:none;padding:14px 18px;display:inline-flex;gap:16px;align-items:center;min-height:46px;border-radius:3px;box-shadow:inset 0 1px 0 #ffffff1b}
.action:hover{background:#374440}.action svg{width:15px;height:15px}
.notice{font-size:12px;color:var(--muted);margin:14px 0 0}
.art{min-height:370px;background:var(--night);position:relative;overflow:hidden;border-radius:5px;display:grid;place-items:center;isolation:isolate}
.art:before,.art:after{content:'';position:absolute;z-index:-1;pointer-events:none}
.art:before{width:85%;height:82%;border:1px solid #d1b77e4f;transform:rotate(-12deg) translate(-5%,7%);background:repeating-linear-gradient(90deg,transparent 0,transparent 47px,#e5d2a712 48px,#e5d2a712 49px);box-shadow:0 0 0 22px #d5c49709}
.art:after{width:78%;height:64%;border:1px solid #c4a66f30;transform:rotate(12deg) translate(11%,-6%);background:linear-gradient(130deg,#ffffff09,transparent)}
.art img{width:min(78%,240px);height:auto;filter:drop-shadow(0 18px 30px #0005)}
.art .art-caption{position:absolute;bottom:21px;left:24px;color:#d7c79e;font-size:10px;letter-spacing:.17em;text-transform:uppercase}
.practice{margin-top:42px;padding-top:21px;border-top:1px solid var(--line)}
.practice h2{margin:0 0 16px;font-size:12px;letter-spacing:.13em;text-transform:uppercase}
.services{display:grid;grid-template-columns:repeat(3,minmax(0,1fr))}
.service{padding:5px 22px 9px 0;display:flex;align-items:flex-start;gap:12px}
.service+.service{padding-left:22px;border-left:1px solid var(--line)}
.number{font-size:11px;color:#96723b;font-weight:800;padding-top:4px}
.service h3{font-size:15px;font-weight:750;line-height:1.35;margin:0 0 5px}
.service p{font-size:12px;line-height:1.5;color:var(--muted);margin:0}
footer{border-top:1px solid var(--line);padding:22px 0 26px;display:flex;align-items:center;justify-content:space-between;gap:16px;font-size:12px;color:var(--muted)}
footer a{font-weight:650;text-decoration:none;border-bottom:1px solid var(--line)}
@media(max-width:850px){header,main,footer{width:calc(100% - 48px)}.hero{grid-template-columns:1fr 0.7fr;gap:24px}.art{min-height:310px}.services{gap:8px}.service,.service+.service{padding-inline:8px;border-left:0}.service:first-child{padding-left:0}}
@media(max-width:620px){header,main,footer{width:calc(100% - 36px)}header{padding:18px 0}.logo{width:160px}.hero{display:flex;flex-direction:column;gap:24px}.intro{padding:0}.art{min-height:220px}.art img{width:140px}.art .art-caption{bottom:14px;left:16px}.lede{margin:18px 0;line-height:1.55}.kicker{font-size:10px;margin:0 0 16px}main{padding:30px 0}.practice{margin-top:27px}.services{display:block}.service,.service+.service{padding:12px 0;border-bottom:1px solid var(--line)}.service:last-child{border-bottom:0}.service p{font-size:12px}footer{align-items:flex-start;flex-direction:column;padding:20px 0}.notice{max-width:100%}}
@media(prefers-reduced-motion:reduce){html{scroll-behavior:auto}}
`;

function page(lang) {
    const x = site[lang];
    const path = lang === 'fr' ? '/fr/' : '/';
    return `<!doctype html>
<html lang="${lang}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Elcomware · ${lang === 'fr' ? 'Concevoir pour mieux travailler' : 'Build for how you work'}</title><meta name="description" content="${x.description}"><link rel="canonical" href="https://elcomware.com${path}"><link rel="alternate" hreflang="en" href="https://elcomware.com/"><link rel="alternate" hreflang="fr" href="https://elcomware.com/fr/"><link rel="alternate" hreflang="x-default" href="https://elcomware.com/"><meta property="og:title" content="Elcomware"><meta property="og:description" content="${x.description}"><meta property="og:url" content="https://elcomware.com${path}"><meta property="og:image" content="https://elcomware.com/assets/icon.png"><meta name="theme-color" content="#f4f0e7"><link rel="icon" href="/assets/icon.png"><style>${css}</style></head><body>
<header><a href="${path}" aria-label="Elcomware"><img class="logo" src="/assets/logo.svg" alt="Elcomware" width="204" height="53"></a><a class="language" href="${x.otherPath}" hreflang="${lang === 'fr' ? 'en' : 'fr'}" lang="${lang === 'fr' ? 'en' : 'fr'}">${x.other}</a></header>
<main><section class="hero"><div class="intro"><p class="kicker">${x.eyebrow}</p><h1>${x.title}<em>${x.emphasis}</em></h1><p class="lede">${x.intro}</p><a class="action" href="mailto:contact@elcomware.com">${x.contact}<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M5 12h14M12 5l7 7-7 7"/></svg></a><p class="notice">${x.notice}</p></div>
<div class="art" aria-hidden="true"><img src="/assets/icon.png" width="192" height="192" alt=""><span class="art-caption">ELCOMWARE / STUDIO</span></div></section>
<section class="practice"><h2>${x.practice}</h2><div class="services">${x.areas.map(([n, title, desc]) => `<article class="service"><span class="number">${n}</span><div><h3>${title}</h3><p>${desc}</p></div></article>`).join('')}</div></section></main>
<footer><span>© ${new Date().getUTCFullYear()} Elcomware · ${x.footer}</span><a href="mailto:contact@elcomware.com">contact@elcomware.com</a></footer></body></html>`;
}

const security = {
    'X-Content-Type-Options': 'nosniff',
    'Referrer-Policy': 'strict-origin-when-cross-origin',
    'Content-Security-Policy':
        "default-src 'none'; style-src 'unsafe-inline'; img-src 'self'; font-src 'self'; base-uri 'none'; frame-ancestors 'none'; form-action 'none'",
};

function response(request, body, status, type, cache) {
    return new Response(request.method === 'HEAD' ? null : body, {
        status,
        headers: { ...security, 'Content-Type': type, 'Cache-Control': cache },
    });
}

export default {
    async fetch(request) {
        const url = new URL(request.url);
        if (request.method !== 'GET' && request.method !== 'HEAD')
            return new Response(null, {
                status: 405,
                headers: { Allow: 'GET, HEAD', ...security },
            });
        if (
            url.hostname === 'www.elcomware.com' ||
            (url.hostname === 'elcomware.com' && url.protocol !== 'https:')
        ) {
            return Response.redirect(
                'https://elcomware.com' + url.pathname + url.search,
                301,
            );
        }
        if (url.pathname === '/fr')
            return Response.redirect('https://elcomware.com/fr/', 301);
        if (Object.hasOwn(assets, url.pathname)) {
            const asset = assets[url.pathname];
            const body = Uint8Array.from(atob(asset.base64), (c) =>
                c.charCodeAt(0),
            );
            return response(
                request,
                body,
                200,
                asset.type,
                'public, max-age=86400',
            );
        }
        if (url.pathname === '/robots.txt')
            return response(
                request,
                'User-agent: *\nAllow: /\nSitemap: https://elcomware.com/sitemap.xml\n',
                200,
                'text/plain; charset=utf-8',
                'public, max-age=300',
            );
        if (url.pathname === '/sitemap.xml')
            return response(
                request,
                '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><url><loc>https://elcomware.com/</loc></url><url><loc>https://elcomware.com/fr/</loc></url></urlset>',
                200,
                'application/xml; charset=utf-8',
                'public, max-age=300',
            );
        if (url.pathname !== '/' && url.pathname !== '/fr/')
            return response(
                request,
                '<!doctype html><html lang="en"><meta charset="utf-8"><title>Page not found · Elcomware</title><h1>Page not found</h1><p><a href="/">Elcomware home</a></p></html>',
                404,
                'text/html; charset=utf-8',
                'no-store',
            );
        return response(
            request,
            page(url.pathname === '/fr/' ? 'fr' : 'en'),
            200,
            'text/html; charset=utf-8',
            'public, max-age=300',
        );
    },
};
