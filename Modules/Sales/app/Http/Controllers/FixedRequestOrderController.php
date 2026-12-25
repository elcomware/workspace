<?php

namespace Modules\Sales\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Sales\Actions\RequestOrderFromFixedRequest;

final class FixedRequestOrderController
{
    public function __construct(private readonly AccessControl $access) {}

    public function __invoke(Request $request, Organization $organization, int $enquiry, RequestOrderFromFixedRequest $action): RedirectResponse
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'sales.manage'), 403);
        $request->validate(['account_id' => ['required', 'integer', 'min:1']]);
        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $order = $action->handle($organization, $actor, $enquiry, $request->integer('account_id'));

        return redirect()->route('sales.orders.index', ['organization' => $organization->slug, 'open' => $order->id]);
    }
}
