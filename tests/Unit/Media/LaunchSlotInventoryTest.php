<?php

use Illuminate\Filesystem\Filesystem;
use Modules\Media\Services\LaunchSlotInventory;

it('matches every stable launch slot to exactly one versioned review candidate without writing data', function (): void {
    $root = dirname(__DIR__, 3);
    $review = json_decode(file_get_contents($root.'/deploy/production/content-review/slot-inventory.json'), true, flags: JSON_THROW_ON_ERROR);
    $actual = (new LaunchSlotInventory)->build($root);
    expect($actual)->toBe($review['slots'])
        ->and($actual)->toHaveCount(49)
        ->and(count(array_filter($actual, fn ($row) => $row['required'])))->toBe(48)
        ->and($review['status'])->toBe('pending-owner-review');
});

it('refuses an ambiguous candidate instead of choosing the first name', function (): void {
    $root = sys_get_temp_dir().'/launch-slots-'.bin2hex(random_bytes(8));
    $base = $root.'/'.LaunchSlotInventory::ROOT;
    mkdir($base.'brand/a', 0700, true);
    mkdir($base.'brand/b', 0700, true);
    mkdir($base.'website', 0700, true);
    try {
        file_put_contents($base.'brand/a/elcomware-logo-horizontal-color-dark-text.svg', 'candidate A');
        file_put_contents($base.'brand/b/elcomware_logo_horizontal_color_dark_text.svg', 'candidate B');
        expect(fn () => (new LaunchSlotInventory)->build($root))->toThrow(RuntimeException::class, 'Expected exactly one candidate for brand.logo.horizontal.');
    } finally {
        (new Filesystem)->deleteDirectory($root);
    }
});
