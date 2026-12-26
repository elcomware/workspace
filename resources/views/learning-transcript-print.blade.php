<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow">
<title>{{ __('Learning transcript') }} · {{ $transcript['course'] }}</title>
<style>
:root{font:13px/1.4 system-ui;color:#16212d;background:#f7f5ee}*{box-sizing:border-box}body{margin:0;padding:1rem}main{max-width:210mm;margin:0 auto;background:#fffdfa;border:1px solid #d6d3c9;padding:1.5rem}header .brand{display:flex;align-items:center;gap:.65rem;margin-bottom:.8rem}.brand img{width:38px;height:38px;object-fit:contain}.brand-name{display:block;font-size:1.12rem;font-weight:750;line-height:1.1}.brand small{display:block;font-size:.52rem;line-height:1.1;margin-top:.15rem}header{border-bottom:2px solid #b39552;padding-bottom:.8rem;margin-bottom:1rem}h1{font-size:1.75rem;margin:.4rem 0}h2{font-size:1.1rem;margin:.25rem 0}small{color:#4f5b66}table{width:100%;border-collapse:collapse;margin:1.25rem 0;table-layout:fixed}th,td{text-align:start;vertical-align:top;padding:.5rem .35rem;overflow-wrap:anywhere;border-bottom:1px solid #d6d3c9}th{background:#eeeae0;font-weight:650}th:first-child{width:48%}tr{break-inside:avoid}footer{border-top:1px solid #d6d3c9;padding-top:.65rem}button{padding:.4rem .7rem;margin-bottom:1rem} @media print{@page{size:A4;margin:14mm}:root,body{padding:0;background:#fff}main{border:0;padding:0;max-width:none}button{display:none}thead{display:table-header-group}} @media(max-width:540px){main{padding:.7rem}th,td{padding:.35rem .15rem;font-size:11px}}
</style>
</head>
<body>
<main>
@unless($preview ?? false)<button onclick="window.print()">{{ __('Print') }}</button>@endunless
<header>
@if($transcript['brand'] !== null)
<div class="brand"><img alt="" src="data:image/png;base64,{{ base64_encode(file_get_contents(base_path('Modules/Learning/resources/certificates/elcomware-mark.png'))) }}"><div><strong class="brand-name">{{ $transcript['brand']['name'] }}</strong><small>{{ $transcript['brand']['tagline'] }}</small></div></div>
@else
<strong>{{ $transcript['issuer'] }}</strong>
@endif
<h1>{{ __('Learning transcript') }}</h1>
<h2>{{ $transcript['course'] }}</h2>
<div>{{ $transcript['learner'] }} · {{ \Carbon\CarbonImmutable::parse($transcript['generatedAt'])->format('d/m/Y') }}</div>
</header>
@php($statuses = ['passed'=>'Passed', 'not_passed'=>'Not passed', 'pending'=>'Pending', 'expired'=>'Expired', 'recorded'=>'Recorded'])
@php($kinds = ['diagnostic'=>'Diagnostic assessment', 'formative'=>'Formative assessment', 'summative'=>'Summative assessment', 'competency'=>'Competency assessment'])
<table>
<thead><tr><th>{{ __('Assessment results') }}</th><th>{{ __('Score') }}</th><th>{{ __('Released') }}</th></tr></thead>
<tbody>
@forelse($transcript['rows'] as $row)
<tr>
<td><strong>{{ $row['title'] }}</strong><br><small>{{ __($kinds[$row['kind']] ?? 'Assessment results') }} · {{ strtoupper($row['locale']) }} · {{ __('Attempt number') }} {{ $row['attempt'] }} · {{ __('Version') }} {{ $row['version'] }}</small></td>
<td>{{ $row['score'] === null ? '—' : \Illuminate\Support\Number::percentage($row['score']/100, 0, 2, app()->getLocale()) }}<br><small>{{ __($statuses[$row['status']] ?? 'Pending') }}</small></td>
<td>{{ $row['releasedAt'] === null ? '—' : \Carbon\CarbonImmutable::parse($row['releasedAt'])->format('d/m/Y') }} @if($row['revision'] > 0)<br><small>{{ __('Grade revision') }} {{ $row['revision'] }}</small>@endif</td>
</tr>
@empty
<tr><td colspan="3">{{ __('No assessment attempts yet.') }}</td></tr>
@endforelse
</tbody>
</table>
<footer><small>{{ __('Only released grades appear. Pending results are not zero.') }}</small><br><small>{{ __('Page') }} {{ $transcript['page'] }} / {{ $transcript['lastPage'] }} · {{ $transcript['total'] }} {{ __('Assessment attempts') }}</small></footer>
</main>
</body>
</html>
