<?php

namespace Modules\Documents\Services\Commerce;

/** Fixed printable A4 HTML stationery, no untrusted markup, links, assets or executable content. */
final class LetterheadRenderer
{
    public const KEY = 'html-print-letterhead';

    public const VERSION = 'letterhead-a4-v1';

    public const FORMAT = 'html';

    // Frozen synthetic reference output for exact template review.
    public const TEMPLATE_FINGERPRINT = '22f595ad1d727afd85ca35a0b4b52318d5e97186d08ff4f40ebf4df3c212cce3';

    public static function render(#[\SensitiveParameter] LetterheadFields $fields): string
    {
        $e = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
        $contact = array_values(array_filter([$fields->email, $fields->phone, $fields->website], static fn (string $value): bool => $value !== ''));
        $details = $contact === [] ? '' : '<div class="contacts">'.implode('<span class="separator"> · </span>', array_map($e, $contact)).'</div>';

        return '<!doctype html><html><head><meta charset="utf-8"><title>'.$e($fields->organization).'</title><style>'
            .'@page{size:A4;margin:0}*{box-sizing:border-box}html,body{margin:0;padding:0}'
            .'body{background:#e9eceb;color:#243138;font:10pt/1.45 Arial,sans-serif}'
            .'.sheet{width:210mm;height:297mm;margin:0 auto;background:#fff;padding:17mm 19mm 13mm;display:flex;flex-direction:column;overflow-wrap:anywhere}'
            .'.header{border-top:2.2pt solid #31565a;padding-top:6mm;border-bottom:0.6pt solid #aec0bf;padding-bottom:5mm}'
            .'.brand{margin:0;color:#243138;font:600 21pt/1.15 Arial,sans-serif;letter-spacing:-0.25pt}'
            .'.tagline{color:#526167;font-size:9pt;margin:1.5mm 0 0}'
            .'.footer{margin-top:auto;border-top:0.6pt solid #aec0bf;padding-top:3mm;color:#526167;font-size:8.25pt;text-align:left}'
            .'.address{margin-bottom:1mm}.separator{color:#31565a;padding:0 1mm}'
            .'@media print{body{background:#fff}.sheet{margin:0;print-color-adjust:exact;-webkit-print-color-adjust:exact}}'
            .'</style></head><body><main class="sheet"><header class="header"><h1 class="brand">'.$e($fields->organization).'</h1>'
            .($fields->tagline === '' ? '' : '<p class="tagline">'.$e($fields->tagline).'</p>')
            .'</header><footer class="footer">'
            .($fields->address === '' ? '' : '<div class="address">'.$e($fields->address).'</div>')
            .$details.'</footer></main></body></html>';
    }
}
