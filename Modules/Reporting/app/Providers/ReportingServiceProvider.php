<?php

namespace Modules\Reporting\Providers;

use Illuminate\Database\Eloquent\Relations\Relation;
use Modules\Reporting\Models\ReportRun;
use Nwidart\Modules\Support\ModuleServiceProvider;

class ReportingServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Reporting';

    protected string $nameLower = 'reporting';

    /** @var string[] */
    protected array $providers = [
        RouteServiceProvider::class,
    ];

    public function boot(): void
    {
        parent::boot();

        // Polymorphic aliases for this module's records (media attachments point at them).
        Relation::morphMap([
            'report_run' => ReportRun::class,
        ]);
    }
}
