<?php

namespace Modules\Learning\Providers;

use Nwidart\Modules\Support\ModuleServiceProvider;

class LearningServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Learning';

    protected string $nameLower = 'learning';

    /** @var string[] */
    protected array $providers = [RouteServiceProvider::class];
}
