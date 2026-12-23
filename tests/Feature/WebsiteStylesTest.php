<?php

use App\Support\PublicSiteStyles;

it('links only allowlisted public static CSS in dependency order without loading scripts', function (): void {
    $manifest = [
        'resources/js/app.tsx' => ['file' => 'assets/app.js', 'css' => ['assets/shared-1.css']],
        'resources/js/pages/welcome.tsx' => [
            'file' => 'assets/welcome.js',
            'imports' => ['a', 'b', 'missing', 3],
            'dynamicImports' => ['editor'],
            'css' => ['assets/page-1.css', 'assets/shared-1.css', 'https://other.test/outside.css'],
        ],
        'a' => ['imports' => ['b'], 'css' => ['assets/a-1.css', 'assets/../escape.css']],
        'b' => ['imports' => ['a'], 'css' => ['assets/b-1.css', 'assets/script.js']],
        'editor' => ['css' => ['assets/not-initial-1.css']],
    ];
    expect(PublicSiteStyles::files('welcome', $manifest))->toBe([
        'assets/b-1.css', 'assets/a-1.css', 'assets/page-1.css',
    ])->and(PublicSiteStyles::files('site/../../dashboard', $manifest))->toBe([])
        ->and(PublicSiteStyles::files('publishing/public-page', $manifest))->toBe([])
        ->and(PublicSiteStyles::files('site/offer', $manifest))->toBe([])
        ->and(PublicSiteStyles::files(['welcome'], $manifest))->toBe([]);
});
