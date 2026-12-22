<?php

use Illuminate\Support\Facades\File;

it('ships English and French labels for the Marketing planner and campaign links', function () {
    $sources = [
        base_path('Modules/Marketing/resources/js/Pages/marketing/index.tsx'),
        base_path('Modules/Marketing/resources/js/Pages/marketing/EnquiryLinkDialog.tsx'),
        base_path('Modules/Marketing/app/Http/Controllers/MarketingController.php'),
        base_path('Modules/Marketing/app/Actions/CreateCampaign.php'),
    ];
    foreach (['en', 'fr'] as $locale) {
        $catalogue = File::json(lang_path($locale.'.json'));
        $missing = [];
        foreach ($sources as $source) {
            preg_match_all(<<<'REGEX'
/(?<![\w.])(?:t|__|trans_choice)\(\s*'((?:\\.|[^'\\])*)'/
REGEX, File::get($source), $matches);
            foreach ($matches[1] as $key) {
                $key = str_replace(["\\'", '\\\\'], ["'", '\\'], $key);
                if (empty($catalogue[$key])) {
                    $missing[] = $key;
                }
            }
        }

        expect($missing)->toBe([]);
        expect($catalogue['Updated :date'])->toContain(':date')
            ->and($catalogue['Marked :count campaign ready|Marked :count campaigns ready'])->toContain(':count');
    }

    $english = File::json(lang_path('en.json'));
    $french = File::json(lang_path('fr.json'));
    expect($english['Campaign planned'])->toBe('Planned')
        ->and($french['Campaign planned'])->toBe('Planifiée')
        ->and($french['Campaign ready'])->toBe('Prête')
        ->and($french['Campaign complete'])->toBe('Terminée')
        ->and($english['Campaign channel: Email'])->toBe('Email')
        ->and($english['Campaign channel: Website'])->toBe('Website')
        ->and($french['Campaign channel: Email'])->toBe('E-mail')
        ->and($french['Campaign channel: Website'])->toBe('Site web')
        ->and(trans_choice('Marked :count campaign ready|Marked :count campaigns ready', 1, [], 'fr'))->toBe('1 campagne prête')
        ->and(trans_choice('Marked :count campaign ready|Marked :count campaigns ready', 2, [], 'fr'))->toBe('2 campagnes prêtes');
});
