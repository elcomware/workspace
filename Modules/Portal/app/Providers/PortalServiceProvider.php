<?php

namespace Modules\Portal\Providers;

use App\Contracts\Commerce\BuyerOrderAccess;
use App\Contracts\Portal\ClientLanding;
use App\Contracts\Portal\PortalGrants;
use Modules\Portal\Services\Contracts\ActiveLanding;
use Modules\Portal\Services\Contracts\CommerceBuyerDirectory;
use Modules\Portal\Services\Contracts\PortalAccessGrants;
use Nwidart\Modules\Support\ModuleServiceProvider;

class PortalServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Portal';

    protected string $nameLower = 'portal';

    /** @var string[] */
    protected array $providers = [
        RouteServiceProvider::class,
    ];

    /** @var array<class-string, class-string> */
    public array $bindings = [
        BuyerOrderAccess::class => CommerceBuyerDirectory::class,
        ClientLanding::class => ActiveLanding::class,
        PortalGrants::class => PortalAccessGrants::class,
    ];
}
