<?php

use App\Support\PublicSiteStyles;

it('prelinks the Page Builder owner CSS only for its workspace entry', function (): void {
    $manifest = [
        'resources/js/app.tsx' => ['css' => ['assets/shared-1.css']],
        'Modules/Publishing/resources/js/Pages/publishing/index.tsx' => [
            'css' => ['assets/page-builder-1.css', 'assets/shared-1.css'],
        ],
    ];

    expect(PublicSiteStyles::files('publishing/index', $manifest))->toBe(['assets/page-builder-1.css'])
        ->and(PublicSiteStyles::files('publishing/../index', $manifest))->toBe([])
        ->and(PublicSiteStyles::files('dashboard/personal-desk', $manifest))->toBe([]);
});
