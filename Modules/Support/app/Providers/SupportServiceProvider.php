<?php

namespace Modules\Support\Providers;

use App\Contracts\Support\ClientSupport;
use App\Contracts\Support\ProjectTickets;
use App\Contracts\Support\ServiceDesk;
use Illuminate\Database\Eloquent\Relations\Relation;
use Modules\Support\Models\Message;
use Modules\Support\Models\Ticket;
use Modules\Support\Services\Contracts\SupportClientSupport;
use Modules\Support\Services\Contracts\SupportProjectTickets;
use Modules\Support\Services\Contracts\SupportServiceDesk;
use Nwidart\Modules\Support\ModuleServiceProvider;

class SupportServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Support';

    protected string $nameLower = 'support';

    /** @var string[] */
    protected array $providers = [
        RouteServiceProvider::class,
    ];

    /** @var array<class-string, class-string> */
    public array $bindings = [
        ClientSupport::class => SupportClientSupport::class,
        ProjectTickets::class => SupportProjectTickets::class,
        ServiceDesk::class => SupportServiceDesk::class,
    ];

    public function boot(): void
    {
        parent::boot();

        // Polymorphic aliases for this module's records (media attachments point at them).
        Relation::morphMap([
            'message' => Message::class,
            'ticket' => Ticket::class,
        ]);
    }
}
