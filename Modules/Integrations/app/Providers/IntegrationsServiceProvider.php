<?php

namespace Modules\Integrations\Providers;

use App\Contracts\Commerce\CheckoutConfigurationIdentity;
use App\Contracts\Commerce\HostedCheckoutResolver;
use Modules\Integrations\Services\Contracts\ConfiguredCheckoutIdentity;
use Modules\Integrations\Services\Contracts\ConfiguredHostedCheckoutResolver;
use Nwidart\Modules\Support\ModuleServiceProvider;

class IntegrationsServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Integrations';

    protected string $nameLower = 'integrations';

    /** @var array<class-string, class-string> */
    public array $bindings = [
        CheckoutConfigurationIdentity::class => ConfiguredCheckoutIdentity::class,
        HostedCheckoutResolver::class => ConfiguredHostedCheckoutResolver::class,
    ];

    /** @var string[] */
    protected array $providers = [
        RouteServiceProvider::class,
    ];
}
