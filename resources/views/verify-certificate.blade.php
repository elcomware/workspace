<!doctype html>
<html lang="{{ $locale }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>{{ __('Certificate verification') }} · Elcomware</title>
    <style>
        :root{font:16px/1.5 system-ui;color:#12161f;background:#f8f6f0}
        *{box-sizing:border-box}body{margin:0;padding:2rem 1rem}main{max-width:40rem;margin:3rem auto}header{display:flex;align-items:center;justify-content:space-between;gap:1rem}h1{font-size:2rem;line-height:1.15;margin:2rem 0 1rem}a{color:#5c431b}article{background:#fffdfa;border:1px solid #c4cbd4;border-top:4px solid #d4a853;border-radius:.5rem;padding:1.5rem;box-shadow:0 2px 8px #12161f12}dt{font-size:.82rem;color:#586371}dd{margin:0 0 1rem;font-weight:600;overflow-wrap:anywhere}code{font-size:.85rem;word-break:break-all}small{display:block;color:#586371}strong.status{display:inline-block;margin-bottom:1rem;padding:.3rem .7rem;border:1px solid #9e7328;border-radius:.25rem}strong.valid{border-color:#16794f;color:#16794f}@media(max-width:480px){main{margin:1rem auto}article{padding:1rem}h1{font-size:1.5rem}}
    </style>
</head>
<body>
<main>
<header><strong>Elcomware</strong><a href="{{ '/'.($locale === 'fr' ? 'en':'fr').'/verify/certificate/'.$credential['reference'] }}">{{ $locale === 'fr' ? 'English' : 'Français' }}</a></header>
<h1>{{ __('Certificate verification') }}</h1>
<article>
    @php($labels = ['valid'=>'Valid certificate','review_required'=>'Review required','withdrawn'=>'Withdrawn','superseded'=>'Superseded'])
    <strong class="status {{ $credential['status'] === 'valid' ? 'valid' : '' }}">{{ __($labels[$credential['status']] ?? 'Unavailable') }}</strong>
    <dl>
        <dt>{{ __('Issuer') }}</dt><dd>{{ $credential['issuer'] }}</dd>
        <dt>{{ __('Reference') }}</dt><dd>{{ $credential['reference'] }}</dd>
        <dt>{{ __('Date issued') }}</dt><dd>{{ \Carbon\CarbonImmutable::parse($credential['issued'])->format('d/m/Y') }}</dd>
        <dt>{{ __('PDF SHA-256 checksum') }}</dt><dd><code>{{ $credential['checksum'] }}</code></dd>
    </dl>
    <small>{{ __('Compare this checksum to the original PDF. No learner name, score or course detail is published.') }}</small>
</article>
</main>
</body>
</html>
