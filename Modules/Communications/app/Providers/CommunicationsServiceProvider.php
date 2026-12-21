<?php

namespace Modules\Communications\Providers;

use App\Contracts\Communications\InboxSummary;
use Modules\Communications\Services\NotificationInboxSummary;
use Nwidart\Modules\Support\ModuleServiceProvider;

class CommunicationsServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Communications';

    protected string $nameLower = 'communications';

    /** @var string[] */
    protected array $providers = [
        RouteServiceProvider::class,
    ];

    /**
     * Core contracts this module implements.
     *
     * @var array<class-string, class-string>
     */
    public array $bindings = [
        InboxSummary::class => NotificationInboxSummary::class,
    ];
}
