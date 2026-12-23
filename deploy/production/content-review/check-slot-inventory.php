<?php

// Read-only candidate verification. Never imports, assigns or publishes media.
use Modules\Media\Services\LaunchSlotInventory;

$root = dirname(__DIR__, 3);
require $root.'/vendor/autoload.php';
$review = json_decode((string) file_get_contents(__DIR__.'/slot-inventory.json'), true, flags: JSON_THROW_ON_ERROR);
$actual = (new LaunchSlotInventory)->build($root);
if ($review['schema'] !== 1 || $review['status'] !== 'pending-owner-review'
    || $review['target'] !== 'elcomware-studio' || $review['slots'] !== $actual) {
    fwrite(STDERR, "Media slot inventory differs from the exact review candidates.\n");
    exit(1);
}
printf("Verified %d candidate slots (%d required); no writes or publication.\n", count($actual), count(array_filter($actual, static fn (array $row): bool => $row['required'])));
