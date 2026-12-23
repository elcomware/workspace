<?php

use Illuminate\Support\Facades\File;

it('provides concise bilingual finance scope notices and help', function () {
    $keys = [
        'VAT returns and filings unavailable',
        'Report scope',
        'These reports support internal management. VAT returns and official filings must be prepared separately.',
        'Statutory payroll unavailable',
        'Payroll scope',
        'Vouchers and estimates are internal. Statutory payroll and official filings must be prepared separately.',
    ];
    $english = File::json(lang_path('en.json'));
    $french = File::json(lang_path('fr.json'));
    foreach ($keys as $key) {
        expect($english[$key] ?? null)->toBe($key)
            ->and($french[$key] ?? null)->toBeString()->not->toBe($key);
    }
});
