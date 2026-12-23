<?php

use App\Support\PublicSiteStyles;

it('prelinks only the Reporting owner CSS and no unrelated workspace assets', function (): void {
    $manifest = [
        'resources/js/app.tsx' => ['css' => ['assets/shared-1.css']],
        'Modules/Reporting/resources/js/Pages/reporting/index.tsx' => [
            'imports' => ['report-shared'],
            'dynamicImports' => ['later'],
            'css' => ['assets/reporting-1.css', 'assets/shared-1.css'],
        ],
        'report-shared' => ['css' => ['assets/report-components-1.css']],
        'later' => ['css' => ['assets/unloaded-1.css']],
    ];

    expect(PublicSiteStyles::files('reporting/index', $manifest))->toBe([
        'assets/report-components-1.css', 'assets/reporting-1.css',
    ])->and(PublicSiteStyles::files('reporting/../reports', $manifest))->toBe([])
        ->and(PublicSiteStyles::files('finance/reports', $manifest))->toBe([])
        ->and(PublicSiteStyles::files('dashboard', $manifest))->toBe([]);
});
