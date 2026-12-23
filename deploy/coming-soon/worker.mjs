/** Serve the temporary bilingual public site without touching application routes. */
const legacy = {
    about: 'approach',
    services: 'services',
    'services/identity': 'identity',
    'services/technology': 'digital',
    'services/environment': 'spaces',
    contact: 'contact',
    privacy: 'privacy',
};

export default {
    async fetch(request, env) {
        const url = new URL(request.url);
        if (!['GET', 'HEAD'].includes(request.method)) {
            return new Response('Method not allowed', {
                status: 405,
                headers: { Allow: 'GET, HEAD' },
            });
        }
        if (url.protocol !== 'https:' || url.hostname === 'www.elcomware.com') {
            url.protocol = 'https:';
            if (url.hostname === 'www.elcomware.com')
                url.hostname = 'elcomware.com';
            return Response.redirect(url.toString(), 301);
        }
        const path = url.pathname.replace(/\/+$/, '');
        if (['/en', '/en/index.html', '/index.html'].includes(path))
            return Response.redirect(new URL('/', url), 301);
        if (['/fr', '/fr/index.html'].includes(path) && url.pathname !== '/fr/')
            return Response.redirect(new URL('/fr/', url), 301);
        const match = path.match(/^\/(en|fr)\/(.+)$/);
        if (match && Object.hasOwn(legacy, match[2])) {
            return Response.redirect(
                new URL(
                    `${match[1] === 'fr' ? '/fr/' : '/'}#${legacy[match[2]]}`,
                    url,
                ),
                302,
            );
        }
        const response = await env.ASSETS.fetch(request);
        const headers = new Headers(response.headers);
        headers.set('X-Content-Type-Options', 'nosniff');
        headers.set('Referrer-Policy', 'strict-origin-when-cross-origin');
        if ((headers.get('Content-Type') || '').includes('text/html')) {
            headers.set(
                'Content-Security-Policy',
                "default-src 'self'; script-src 'none'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self'; object-src 'none'; base-uri 'none'; frame-ancestors 'none'; form-action 'none'",
            );
            headers.set('Cache-Control', 'public,max-age=0,must-revalidate');
        }
        if (response.status >= 400 || url.hostname !== 'elcomware.com')
            headers.set('X-Robots-Tag', 'noindex');
        return new Response(response.body, {
            status: response.status,
            statusText: response.statusText,
            headers,
        });
    },
};
