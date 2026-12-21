<?php

namespace Modules\Jurisdictions\Providers;

use App\Contracts\Jurisdictions\JurisdictionPacks;
use Modules\Jurisdictions\Services\Contracts\DatabaseJurisdictionPacks;
use Nwidart\Modules\Support\ModuleServiceProvider;

class JurisdictionsServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Jurisdictions';

    protected string $nameLower = 'jurisdictions';

    /** @var array<class-string, class-string> */
    public array $bindings = [
        JurisdictionPacks::class => DatabaseJurisdictionPacks::class,
    ];

    /** @var string[] */
    protected array $providers = [
        RouteServiceProvider::class,
    ];
}
