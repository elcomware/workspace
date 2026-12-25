<?php

namespace Modules\Documents\Services\Commerce;

/** Fixed, portable email table. Pure UTF8 HTML, no network, filesystem, browser or external assets. */
final class SignatureRenderer
{
    public const KEY = 'html-email-signature';

    public const VERSION = 'signature-table-v1';

    public const FORMAT = 'html';

    // Frozen synthetic reference output for review of this exact renderer version.
    public const TEMPLATE_FINGERPRINT = 'a86df19a46f53a4fe81dbec62c3ef4e9c970632cb8b4e8b218e91cd186725b92';

    public static function render(#[\SensitiveParameter] SignatureFields $fields): string
    {
        $e = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
        $contacts = [
            '<a href="mailto:'.$e(str_replace('%40', '@', rawurlencode($fields->email))).'" style="color:#31565a;text-decoration:none">'.$e($fields->email).'</a>',
        ];
        if ($fields->phone !== '') {
            $tel = preg_replace('/[^+0-9]/', '', $fields->phone) ?? '';
            $contacts[] = '<a href="tel:'.$e($tel).'" style="color:#31565a;text-decoration:none">'.$e($fields->phone).'</a>';
        }
        if ($fields->website !== '') {
            $contacts[] = '<a href="'.$e($fields->website).'" style="color:#31565a;text-decoration:none">'.$e($fields->website).'</a>';
        }
        $meta = implode(' · ', array_map($e, array_values(array_filter([$fields->title, $fields->organization], static fn (string $v): bool => $v !== ''))));

        return '<!doctype html><html><head><meta charset="utf-8"><title>Email signature</title></head><body>'
            .'<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="font-family:Arial,sans-serif;color:#243138;line-height:1.45"><tr>'
            .'<td style="border-left:3px solid #31565a;padding:3px 0 3px 13px"><strong style="font-size:16px">'.$e($fields->name).'</strong>'
            .($meta === '' ? '' : '<br><span style="font-size:13px;color:#526167">'.$meta.'</span>')
            .'<br><span style="font-size:12px">'.implode('<br>', $contacts).'</span>'
            .'</td></tr></table></body></html>';
    }
}
