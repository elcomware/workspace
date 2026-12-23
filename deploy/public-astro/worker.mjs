const origin = 'https://elcomware.com';
const security = {
    'X-Content-Type-Options': 'nosniff',
    'Referrer-Policy': 'strict-origin-when-cross-origin',
};
const csp =
    "default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self'; media-src 'self'; connect-src 'self'; object-src 'none'; base-uri 'none'; frame-ancestors 'none'; form-action 'none'";

export default {
    async fetch(request, env) {
        const url = new URL(request.url);
        if (request.method !== 'GET' && request.method !== 'HEAD') {
            return new Response(null, {
                status: 405,
                headers: { Allow: 'GET, HEAD', ...security },
            });
        }
        if (
            url.hostname === 'www.elcomware.com' ||
            (url.hostname === 'elcomware.com' && url.protocol !== 'https:')
        ) {
            const canonical = new URL(origin);
            canonical.pathname = url.pathname;
            canonical.search = url.search;
            return Response.redirect(canonical, 301);
        }
        if (['/en', '/en/', '/en/index.html'].includes(url.pathname)) {
            const canonical = new URL(url);
            canonical.pathname = '/';
            return Response.redirect(canonical, 301);
        }
        const asset = await env.ASSETS.fetch(request);
        const headers = new Headers(asset.headers);
        for (const [key, value] of Object.entries(security))
            headers.set(key, value);
        if (headers.get('Content-Type')?.startsWith('text/html')) {
            headers.set('Content-Security-Policy', csp);
            headers.set('Cache-Control', 'public, max-age=0, must-revalidate');
        }
        if (url.hostname !== 'elcomware.com' || asset.status >= 400)
            headers.set('X-Robots-Tag', 'noindex');
        if (
            url.pathname.startsWith('/_astro/') &&
            (asset.status === 200 || asset.status === 304)
        ) {
            headers.set('Cache-Control', 'public, max-age=31536000, immutable');
        }
        return new Response(asset.body, {
            status: asset.status,
            statusText: asset.statusText,
            headers,
        });
    },
};
