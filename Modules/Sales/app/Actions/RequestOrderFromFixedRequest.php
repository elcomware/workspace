<?php

namespace Modules\Sales\Actions;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Sales\Models\Contact;
use Modules\Sales\Models\Enquiry;
use Modules\Sales\Models\Opportunity;
use Modules\Sales\Models\PipelineStage;
use Modules\Sales\Models\SalesOrder;
use Modules\Sales\Services\FixedRequestOrderSource;
use Modules\Sales\Services\SalesDashboardData;

final class RequestOrderFromFixedRequest
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly AuditTrail $audit,
        private readonly RequestOrder $request,
    ) {}

    public function handle(Organization $organization, Membership $actor, int $enquiryId, int $accountId): SalesOrder
    {
        return DB::transaction(function () use ($organization, $actor, $enquiryId, $accountId): SalesOrder {
            // Same authorization and organisation lock order as canonical RequestOrder.
            $actor = $this->access->lockGlobalPermission($organization, $actor, 'sales.orders.view');
            $actor = $this->access->lockGlobalPermission($organization, $actor, 'sales.orders.create');
            $actor = $this->access->lockGlobalPermission($organization, $actor, 'sales.pipeline.view');
            $actor = $this->access->lockGlobalPermission($organization, $actor, 'sales.accounts.view');
            Organization::query()->whereKey($organization->id)->lockForUpdate()->firstOrFail(['id']);
            $enquiry = Enquiry::query()->where('organization_id', $organization->id)->whereKey($enquiryId)->lockForUpdate()->firstOrFail();
            $raw = DB::table('enquiry_fixed_requests')->where('organization_id', $organization->id)->where('enquiry_id', $enquiryId)
                ->lockForUpdate()->value('snapshot');
            $snapshot = FixedRequestOrderSource::decode($raw);
            abort_unless($snapshot !== null, 404);

            $linkedId = DB::table('sales_order_enquiry_sources')->where('organization_id', $organization->id)->where('enquiry_id', $enquiryId)->value('sales_order_id');
            if ($linkedId !== null) {
                $existing = SalesOrder::query()->where('organization_id', $organization->id)->findOrFail((int) $linkedId);
                if ($existing->account_id !== $accountId) {
                    throw ValidationException::withMessages(['account_id' => __('This request already belongs to another order account.')]);
                }

                return $existing;
            }

            $reference = FixedRequestOrderSource::reference($snapshot, $organization->id);
            if ($reference === null) {
                throw ValidationException::withMessages(['offer_code' => __('The reviewed offer is no longer current. Obtain a new request.')]);
            }

            $opportunity = Opportunity::query()->where('organization_id', $organization->id)->where('enquiry_id', $enquiry->id)->lockForUpdate()->first();
            $stage = $opportunity === null ? null : PipelineStage::query()->where('organization_id', $organization->id)->whereKey($opportunity->stage_id)->firstOrFail();
            if ($enquiry->status === 'lost' || ($stage !== null && ! in_array(SalesDashboardData::lane($stage->name), ['New', 'Discovery', 'Proposal'], true))) {
                throw ValidationException::withMessages(['offer_code' => __('This enquiry is closed. Reopen it before requesting an order.')]);
            }

            $contact = $enquiry->contact_id === null ? null : Contact::query()->where('organization_id', $organization->id)->whereKey($enquiry->contact_id)->lockForUpdate()->firstOrFail();
            if (($contact !== null && $contact->account_id !== $accountId) || ($opportunity !== null && $opportunity->account_id !== $accountId)) {
                throw ValidationException::withMessages(['account_id' => __('Choose the client account already associated with this enquiry.')]);
            }

            // No client-supplied price, policy, revision or acceptance. Canonical
            // RequestOrder locks the account and current policy and creates only requested status.
            $order = $this->request->handle(
                $organization, $actor, $accountId, $reference['offer_code'], $reference['currency'],
                $reference['policy_id'], (string) Str::uuid(),
            );
            $line = $order->line()->firstOrFail();
            if (! FixedRequestOrderSource::matchesOrder($snapshot, $order, $line)) {
                throw ValidationException::withMessages(['offer_code' => __('The reviewed offer is no longer current. Obtain a new request.')]);
            }

            DB::table('sales_order_enquiry_sources')->insert([
                'organization_id' => $organization->id, 'enquiry_id' => $enquiryId,
                'sales_order_id' => $order->id, 'created_at' => now(),
            ]);
            $this->audit->record($organization, $actor, 'sales.order.linked_to_reviewed_enquiry', 'sales_order', $order->id, ['enquiry_id' => $enquiryId]);

            return $order;
        });
    }
}
