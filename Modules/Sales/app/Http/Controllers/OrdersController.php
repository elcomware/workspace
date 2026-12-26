<?php

namespace Modules\Sales\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Contracts\Catalogue\PurchasableOffers;
use App\Contracts\Catalogue\PurchaseSnapshot;
use App\Models\Membership;
use App\Models\Organization;
use App\Support\Access\RequestPermissionSnapshot;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Modules\Sales\Actions\RequestOrder;
use Modules\Sales\Actions\ReviewOrder;
use Modules\Sales\Models\Account;
use Modules\Sales\Models\SalesOrder;
use Modules\Sales\Services\OrderRegister;
use Symfony\Component\HttpFoundation\Response;

final class OrdersController
{
    public function __construct(private readonly AccessControl $access, private readonly RequestPermissionSnapshot $permissions) {}

    public function index(Request $request, Organization $organization, OrderRegister $register): Response
    {
        $actor = $this->actor($request, $organization);
        $codes = $this->permissions->codes($request, $organization, $actor);
        $operations = [];
        foreach (['create', 'confirm', 'accept', 'cancel', 'export'] as $operation) {
            $operations[$operation] = $this->access->allowsPermissionCodes($codes, 'sales.orders.'.$operation);
        }
        $request->validate(['open' => ['nullable', 'integer', 'min:1']]);

        $data = $register->forOrganization($organization, $request->filled('open') ? $request->integer('open') : null);
        if ($data['selected'] !== null && ! $this->access->allowsPermissionCodes($codes, 'sales.pipeline.view')) {
            $data['selected']['source_request'] = null;
        }
        $response = Inertia::render('sales/orders', [
            'organization' => ['slug' => $organization->slug, 'name' => $organization->name],
            'today' => now()->toDateString(),
            'orderOperations' => $operations,
            ...$data,
        ])->toResponse($request);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    public function options(Request $request, Organization $organization, PurchasableOffers $offers): JsonResponse
    {
        $this->actor($request, $organization, 'create');
        $request->validate(['account_search' => ['nullable', 'string', 'max:100'], 'offer_search' => ['nullable', 'string', 'max:100']]);
        $query = Account::query()->where('organization_id', $organization->id)->where('status', 'active');
        if ($request->filled('account_search')) {
            $query->whereRaw('lower(name) like ?', ['%'.mb_strtolower($request->string('account_search')->toString()).'%']);
        }

        return response()->json([
            'accounts' => $query->orderBy('name')->orderBy('id')->limit(50)->get(['id', 'name']),
            'offers' => array_map(static fn (PurchaseSnapshot $o): array => [
                'id' => $o->id, 'code' => $o->offerCode, 'title_en' => $o->titleEn, 'title_fr' => $o->titleFr,
                'currency' => $o->currency, 'minor_units' => $o->minorUnits, 'total' => $o->total,
            ], $offers->options($organization->id, $request->string('offer_search')->toString(), now()->toDateString())),
        ])->header('Cache-Control', 'no-store');
    }

    public function store(Request $request, Organization $organization, RequestOrder $action): RedirectResponse
    {
        $actor = $this->actor($request, $organization, 'create');
        $request->validate([
            'account_id' => ['required', 'integer', 'min:1'], 'offer_code' => ['required', 'string', 'max:80'],
            'currency' => ['required', 'string', 'regex:/^[A-Z]{3}$/D'], 'policy_id' => ['required', 'integer', 'min:1'], 'request_id' => ['required', 'uuid:4'],
        ]);
        $order = $action->handle($organization, $actor, $request->integer('account_id'), $request->string('offer_code')->toString(),
            $request->string('currency')->toString(), $request->integer('policy_id'), $request->string('request_id')->toString());

        return redirect()->route('sales.orders.index', ['organization' => $organization->slug, 'open' => $order->id]);
    }

    public function confirm(Request $request, Organization $organization, SalesOrder $order, ReviewOrder $action): RedirectResponse
    {
        $actor = $this->actor($request, $organization, 'confirm');
        $request->validate(['revision' => ['required', 'integer', 'min:1']]);
        $action->confirm($organization, $actor, $order, $request->integer('revision'));

        return back();
    }

    public function accept(Request $request, Organization $organization, SalesOrder $order, ReviewOrder $action): RedirectResponse
    {
        $actor = $this->actor($request, $organization, 'accept');
        $request->validate(['revision' => ['required', 'integer', 'min:1'], 'buyer_accepted_on' => ['required', 'date_format:Y-m-d'], 'acceptance_reference' => ['required', 'string', 'max:160']]);
        $action->accept($organization, $actor, $order, $request->integer('revision'), $request->string('buyer_accepted_on')->toString(), $request->string('acceptance_reference')->toString());

        return back();
    }

    public function cancel(Request $request, Organization $organization, SalesOrder $order, ReviewOrder $action): RedirectResponse
    {
        $actor = $this->actor($request, $organization, 'cancel');
        $request->validate(['revision' => ['required', 'integer', 'min:1'], 'reason' => ['required', 'string', 'max:500']]);
        $action->cancel($organization, $actor, $order, $request->integer('revision'), $request->string('reason')->toString());

        return back();
    }

    private function actor(Request $request, Organization $organization, string $operation = 'view'): Membership
    {
        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $codes = $this->permissions->codes($request, $organization, $actor);
        abort_unless($this->access->allowsPermissionCodes($codes, 'sales.orders.view') && ($operation === 'view' || $this->access->allowsPermissionCodes($codes, 'sales.orders.'.$operation)), 403);

        return $actor;
    }
}
