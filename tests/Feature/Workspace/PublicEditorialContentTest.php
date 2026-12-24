<?php

it('keeps all three original journal guides substantial and aligned in the two source inventories', function () {
    $load = fn (string $path) => collect(json_decode((string) file_get_contents(base_path($path)), true, flags: JSON_THROW_ON_ERROR))->keyBy('id');
    $source = $load('resources/js/pages/site/content/entries.json');
    $demo = $load('Modules/Publishing/database/seeders/data/cms-entries.json');

    foreach (['brand-guide', 'handoffs', 'shared-desk'] as $id) {
        foreach (['en', 'fr'] as $locale) {
            $copy = $source[$id]['published'][$locale];
            expect($copy)->toBe($demo[$id]['published'][$locale])
                ->and(explode("\n\n", $copy['body']))->toHaveCount(5)
                ->and(mb_strlen($copy['body']))->toBeGreaterThan(1200);
        }
        expect(is_file(public_path("editorial/{$id}.svg")))->toBeTrue();
    }
});
