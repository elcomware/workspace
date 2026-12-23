<?php

use App\Support\PublicSiteStyles;

it('prelinks the Sales owner CSS only for its workspace entry', function (): void {
    $manifest = [
        'resources/js/app.tsx' => ['css' => ['assets/shared-1.css']],
        'Modules/Sales/resources/js/Pages/sales/index.tsx' => [
            'css' => ['assets/sales-1.css', 'assets/shared-1.css'],
        ],
    ];

    expect(PublicSiteStyles::files('sales/index', $manifest))->toBe(['assets/sales-1.css'])
        ->and(PublicSiteStyles::files('sales/../index', $manifest))->toBe([])
        ->and(PublicSiteStyles::files('dashboard/personal-desk', $manifest))->toBe([]);
});
