<!DOCTYPE html>
<html lang="{{ $publicSeo->language ?? str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ ($appearance ?? 'light') == 'dark' ? 'dark' : 'light' }}" @class(['dark' => ($appearance ?? 'light') == 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        {{-- Inline script to detect system dark mode preference and apply it immediately --}}
        <script>
            (function() {
                const appearance = '{{ $appearance ?? "light" }}';

                if (appearance === 'system') {
                    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
                    document.documentElement.dataset.theme = prefersDark ? 'dark' : 'light';

                    if (prefersDark) {
                        document.documentElement.classList.add('dark');
                    }
                }
            })();
        </script>

        {{-- Inline font + background to prevent Vite-origin 404s and theme flash --}}
        <style>
            @font-face {
                font-family: Inter;
                src: url('{{ asset('fonts/inter.woff2') }}') format('woff2');
                font-weight: 100 900;
                font-display: swap;
            }

            html {
                background-color: #edeae2;
            }

            html.dark {
                background-color: #10151d;
            }
        </style>

        <link rel="icon" href="/favicon.ico" sizes="48x48">
        <link rel="icon" type="image/png" sizes="32x32" href="/favicon-32x32.png">
        <link rel="icon" type="image/png" sizes="16x16" href="/favicon-16x16.png">
        <link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png">
        <link rel="mask-icon" href="/safari-pinned-tab.svg" color="#181E2A">
        <link rel="manifest" href="/site.webmanifest">
        <meta name="theme-color" content="#181E2A">
        @php
            $mediaSlots = \App\Support\PublicSiteSlots::all();
            $slotCss = \App\Support\PublicSiteSlots::cssVariables();
            $ogImage = $mediaSlots['og.default'] ?? null;
        @endphp
        @if ($ogImage !== null && $ogImage->url !== '')
            <meta property="og:image" content="{{ url($ogImage->url) }}">
            <meta property="og:image:width" content="1200">
            <meta property="og:image:height" content="630">
            <meta name="twitter:card" content="summary_large_image">
        @endif
        @if ($slotCss !== '')
            <style id="media-slots">{!! $slotCss !!}</style>
        @endif


        @include('site.seo')

        @viteReactRefresh
        @vite([isset($publicSeo) ? 'resources/css/public-site.css' : 'resources/css/app.css', 'resources/js/app.tsx'])
        @isset($publicSeo)
            @foreach (app(\App\Support\PublicSiteStyles::class)->urls($page['component'] ?? null) as $publicStylesheet)
                <link rel="stylesheet" href="{{ $publicStylesheet }}">
            @endforeach
        @endisset
        <x-inertia::head>
            <title>{{ config('app.name', 'Laravel') }}</title>
        </x-inertia::head>
    </head>
    <body class="font-sans antialiased">
        <x-inertia::app />
    </body>
</html>
