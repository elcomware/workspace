<?php

use App\Support\PublicSiteStyles;

it('prelinks only the named My Work page styles and not its lazy chunks', function (): void {
    $manifest = [
        'resources/js/app.tsx' => ['css' => ['assets/shared-1.css']],
        'resources/js/pages/dashboard/personal-desk.tsx' => [
            'imports' => ['personal-work'],
            'css' => ['assets/shared-1.css'],
        ],
        'personal-work' => [
            'css' => ['assets/personal-work-1.css'],
            'dynamicImports' => ['editor'],
        ],
        'editor' => ['css' => ['assets/editor-1.css']],
    ];

    expect(PublicSiteStyles::files('dashboard/personal-desk', $manifest))->toBe(['assets/personal-work-1.css'])
        ->and(PublicSiteStyles::files('dashboard', $manifest))->toBe([])
        ->and(PublicSiteStyles::files('dashboard/personal-work', $manifest))->toBe([]);
});
