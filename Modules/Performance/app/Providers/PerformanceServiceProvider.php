<?php

namespace Modules\Performance\Providers;

use Illuminate\Database\Eloquent\Relations\Relation;
use Modules\Performance\Models\GoalEvidence;
use Nwidart\Modules\Support\ModuleServiceProvider;

class PerformanceServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Performance';

    protected string $nameLower = 'performance';

    /** @var string[] */
    protected array $providers = [
        RouteServiceProvider::class,
    ];

    public function boot(): void
    {
        parent::boot();

        // Polymorphic aliases for this module's records (media attachments point at them).
        Relation::morphMap([
            'goal_evidence' => GoalEvidence::class,
        ]);
    }
}
