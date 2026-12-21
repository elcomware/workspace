<?php

namespace Modules\Operations\Providers;

use Nwidart\Modules\Support\ModuleServiceProvider;

class OperationsServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Operations';

    protected string $nameLower = 'operations';

    /** @var string[] */
    protected array $providers = [
        RouteServiceProvider::class,
    ];
}
