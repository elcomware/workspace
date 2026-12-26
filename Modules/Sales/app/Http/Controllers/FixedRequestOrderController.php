<?php

namespace Modules\Sales\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Models\Membership;
use App\Models\Organization;
use App\Support\Access\RequestPermissionSnapshot;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Sales\Actions\RequestOrderFromFixedRequest;

final class FixedRequestOrderController
{
    public function __construct(private readonly AccessControl $access, private readonly RequestPermissionSnapshot $permissions) {}

    public function __invoke(Request $request, Organization $organization, int $enquiry, RequestOrderFromFixedRequest $action): RedirectResponse
    {
        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $codes = $this->permissions->codes($request, $organization, $actor);
        abort_unless($this->access->allowsPermissionCodes($codes, 'sales.pipeline.view')
            && $this->access->allowsPermissionCodes($codes, 'sales.accounts.view')
            && $this->access->allowsPermissionCodes($codes, 'sales.orders.view')
            && $this->access->allowsPermissionCodes($codes, 'sales.orders.create'), 403);
        $request->validate(['account_id' => ['required', 'integer', 'min:1']]);
        $order = $action->handle($organization, $actor, $enquiry, $request->integer('account_id'));

        return redirect()->route('sales.orders.index', ['organization' => $organization->slug, 'open' => $order->id]);
    }
}
