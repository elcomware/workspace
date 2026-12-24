<?php

use App\Support\TranslationCatalogueSource;

require __DIR__.'/../../app/Support/TranslationCatalogueSource.php';

$mode = $argv[1] ?? '--check';
if (! in_array($mode, ['--check', '--write'], true)) {
    fwrite(STDERR, "Usage: php scripts/agent/build-translation-catalogues.php [--check|--write]\n");
    exit(2);
}

try {
    $root = __DIR__.'/../../lang';
    $compiled = (new TranslationCatalogueSource)->compile($root.'/catalogues');
    // Validate every domain and locale before touching any generated output.
    foreach ($compiled as $locale => $messages) {
        $path = $root.'/'.$locale.'.json';
        $expected = TranslationCatalogueSource::json($messages);
        if ($mode === '--write') {
            if (file_put_contents($path, $expected) === false) {
                throw new RuntimeException('Cannot generate '.$locale.' dictionary.');
            }
        } elseif (! is_file($path) || file_get_contents($path) !== $expected) {
            throw new RuntimeException('Generated '.$locale.' dictionary is stale; rebuild the catalogues.');
        }
        echo $locale.': '.count($messages)." translation keys\n";
    }
    echo "Translation catalogues are consistent.\n";
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage().PHP_EOL);
    exit(1);
}
