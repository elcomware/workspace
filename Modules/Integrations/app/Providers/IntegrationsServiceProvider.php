<?php

namespace Modules\Integrations\Providers;

use Nwidart\Modules\Support\ModuleServiceProvider;

class IntegrationsServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Integrations';

    protected string $nameLower = 'integrations';

    /** @var string[] */
    protected array $providers = [
        RouteServiceProvider::class,
    ];
}
