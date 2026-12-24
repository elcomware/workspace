<?php

use App\Support\TranslationCatalogueSource;
use Illuminate\Filesystem\Filesystem;

it('ships generated Laravel and frontend dictionaries exactly matching the domain catalogues', function () {
    $root = dirname(__DIR__, 2).'/lang';
    $compiled = (new TranslationCatalogueSource)->compile($root.'/catalogues');
    expect(array_keys($compiled))->toContain('en', 'fr');
    foreach ($compiled as $locale => $messages) {
        expect(count($messages))->toBeGreaterThan(4000);
        expect(file_get_contents($root.'/'.$locale.'.json'))->toBe(TranslationCatalogueSource::json($messages));
    }
});

it('rejects duplicate, missing and incompatible translation entries before generating output', function () {
    $paths = sys_get_temp_dir().'/workspace-catalogue-'.bin2hex(random_bytes(8));
    $files = new Filesystem;
    try {
        foreach (['en', 'fr'] as $locale) {
            $files->ensureDirectoryExists($paths.'/'.$locale);
        }
        file_put_contents($paths.'/en/common.json', TranslationCatalogueSource::json(['Hello :name' => 'Hello :name']));
        file_put_contents($paths.'/fr/common.json', TranslationCatalogueSource::json(['Hello :name' => 'Bonjour :name']));
        $compiler = new TranslationCatalogueSource;
        expect($compiler->compile($paths)['fr'])->toBe(['Hello :name' => 'Bonjour :name']);

        file_put_contents($paths.'/fr/common.json', TranslationCatalogueSource::json(['Hello :name' => 'Bonjour']));
        expect(fn () => $compiler->compile($paths))->toThrow(RuntimeException::class);
        file_put_contents($paths.'/fr/common.json', TranslationCatalogueSource::json(['Different' => 'Différent']));
        expect(fn () => $compiler->compile($paths))->toThrow(RuntimeException::class);
        file_put_contents($paths.'/fr/common.json', TranslationCatalogueSource::json(['Hello :name' => 'Bonjour :name']));
        foreach (['en', 'fr'] as $locale) {
            file_put_contents($paths.'/'.$locale.'/second.json', TranslationCatalogueSource::json(['Hello :name' => 'Duplicate :name']));
        }
        expect(fn () => $compiler->compile($paths))->toThrow(RuntimeException::class);
        unlink($paths.'/en/second.json');
        unlink($paths.'/fr/second.json');
        file_put_contents($paths.'/en/common.json', "{\n    \"Hello :name\": \"Hello :name\",\n    \"Hello :name\": \"Duplicate :name\"\n}\n");
        expect(fn () => $compiler->compile($paths))->toThrow(RuntimeException::class);
    } finally {
        $files->deleteDirectory($paths);
    }
});
