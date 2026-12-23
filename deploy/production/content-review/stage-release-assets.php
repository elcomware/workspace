<?php

// Invoked only inside the isolated release builder's extracted source.
$root = dirname(__DIR__, 3);
$manifest = json_decode(file_get_contents(__DIR__.'/manifest.json'), true, flags: JSON_THROW_ON_ERROR);
$sources = [
    'brand-logo' => 'docs/prototype-v11/prototype/public/brand/elcomware-dark.svg',
    'favicon' => 'docs/prototype-v11/prototype/public/brand/favicon.svg',
    'hero-poster' => 'docs/prototype-v11/prototype/public/images/elcomware-film.webp',
];
$assets = [];
foreach ($manifest['media'] as $entry) {
    $role = $entry['role'];
    if (! isset($sources[$role])) {
        continue;
    }
    $source = $sources[$role];
    if (isset($assets[$role]) || $entry['source'] !== $source) {
        throw new RuntimeException('Unexpected launch asset inventory.');
    }
    $file = $root.'/'.$source;
    $bytes = is_file($file) && ! is_link($file) ? file_get_contents($file) : false;
    if ($bytes === false || strlen($bytes) !== $entry['bytes'] || ! hash_equals($entry['sha256'], hash('sha256', $bytes))) {
        throw new RuntimeException('Reviewed launch asset missing or changed.');
    }
    $assets[$role] = $bytes;
}
if (count($assets) !== count($sources)) {
    throw new RuntimeException('Incomplete launch asset inventory.');
}
$target = __DIR__.'/release-assets';
if (file_exists($target) || is_link($target) || ! mkdir($target, 0700)) {
    throw new RuntimeException('Expected a new isolated launch asset directory.');
}
foreach ($assets as $role => $bytes) {
    $file = $target.'/'.basename($sources[$role]);
    if (file_put_contents($file, $bytes) !== strlen($bytes) || ! chmod($file, 0640)) {
        throw new RuntimeException('Unable to stage reviewed launch asset.');
    }
}
echo "Three reviewed reference assets staged for the release.\n";
