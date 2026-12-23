<?php

use Tests\TestCase;

uses(TestCase::class);

it('provides unique renderable section icons with localized names in both languages', function (): void {
    $registry = file_get_contents(resource_path('js/pages/site/lib/icons.ts'));
    $picker = file_get_contents(base_path('Modules/Publishing/resources/js/Components/pages/site-icons.ts'));
    preg_match_all('/^    (\w+):/m', $registry, $rendered);
    preg_match_all("/\{ id: '([^']+)', label: '([^']+)' \}/", $picker, $choices);
    $ids = $choices[1];
    expect($ids)->toHaveCount(81)
        ->and(array_unique($ids))->toBe($ids)
        ->and(array_values(array_diff($rendered[1], $ids)))->toBe(['next', 'back', 'diagonal', 'identity', 'technology', 'environment'])
        ->and(array_diff($ids, $rendered[1]))->toBe([]);
    foreach (['en', 'fr'] as $locale) {
        $catalogue = json_decode(file_get_contents(lang_path($locale.'.json')), true, flags: JSON_THROW_ON_ERROR);
        foreach ($choices[2] as $label) {
            expect($catalogue[$label] ?? '')->not->toBeEmpty();
        }
    }
});
