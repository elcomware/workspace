@if (isset($publicSeo))
    @if ($publicSeo->noIndex)
        <meta name="robots" content="noindex">
    @else
        <link rel="canonical" href="{{ $publicSeo->canonical }}">
        @foreach ($publicSeo->alternates as $language => $url)
            <link rel="alternate" hreflang="{{ $language }}" href="{{ $url }}">
        @endforeach
    @endif
@endif
