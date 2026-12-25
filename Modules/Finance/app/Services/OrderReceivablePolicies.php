<?php

namespace Modules\Finance\Services;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\Approvals;
use App\Contracts\Access\AuditTrail;
use App\Contracts\Access\ConfigurationApproval;
use App\Contracts\Access\LegalEntities;
use App\Contracts\Access\LegalEntitySummary;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Models\LedgerAccount;
use Modules\Finance\Models\OrderReceivablePolicy;

/** Approved seller accounting mapping for one exact reviewed fiscal tax activation. */
final class OrderReceivablePolicies
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly Approvals $approvals,
        private readonly AuditTrail $audit,
        private readonly LegalEntities $entities,
        private readonly ReviewedInvoiceApplicationPolicy $tax,
    ) {}

    public function submit(Organization $org, Membership $actor, int $sellerId, int $activationId, int $receivableId, int $revenueId, ?int $taxId, int $reviewerId, ?int $expectedLatest): OrderReceivablePolicy
    {
        return DB::transaction(function () use ($org, $actor, $sellerId, $activationId, $receivableId, $revenueId, $taxId, $reviewerId, $expectedLatest): OrderReceivablePolicy {
            Organization::query()->whereKey($org->id)->lockForUpdate()->firstOrFail();
            $seller = $this->seller($org, $sellerId);
            $actor = $this->access->lockGlobalPermission($org, $actor, 'finance.manage');
            $reviewer = Membership::query()->where('organization_id', $org->id)->whereKey($reviewerId)->first();
            if ($reviewer === null || $reviewer->user_id === $actor->user_id || ! in_array($reviewerId, array_column($this->approvals->configurationReviewers($org->id, $actor->user_id, $actor->user_id), 'id'), true)) {
                $this->invalid();
            }
            $this->access->lockGlobalPermission($org, $reviewer, 'finance.manage');
            $previous = OrderReceivablePolicy::query()->where('organization_id', $org->id)->where('legal_entity_id', $sellerId)->where('activation_id', $activationId)->latest('version')->first();
            if ($previous?->id !== $expectedLatest || in_array($previous?->status, ['pending', 'approved'], true)) {
                $this->invalid();
            }
            $policy = OrderReceivablePolicy::query()->create([
                'organization_id' => $org->id, 'legal_entity_id' => $sellerId, 'activation_id' => $activationId, 'version' => ($previous->version ?? 0) + 1,
                'currency' => $seller->currency, 'receivable_account_id' => $receivableId, 'revenue_account_id' => $revenueId, 'tax_account_id' => $taxId,
                'author_id' => $actor->id, 'reviewer_id' => $reviewerId, 'status' => 'pending',
            ]);
            $binding = $this->mapping($org, $seller, $policy, now()->toDateString());
            $approval = $this->approvals->openConfiguration($org, $actor, $reviewerId, new ConfigurationApproval($binding, $actor->user_id));
            $policy->forceFill(['binding' => $binding, 'approval_id' => $approval])->save();
            $this->record($org, $actor, $policy, 'submitted');

            return $policy;
        });
    }

    public function decide(Organization $org, Membership $actor, int $sellerId, int $id, string $binding, string $decision): OrderReceivablePolicy
    {
        return DB::transaction(function () use ($org, $actor, $sellerId, $id, $binding, $decision): OrderReceivablePolicy {
            Organization::query()->whereKey($org->id)->lockForUpdate()->firstOrFail();
            $seller = $this->seller($org, $sellerId);
            $actor = $this->access->lockGlobalPermission($org, $actor, 'access.manage');
            $policy = $this->policy($org, $sellerId, $id);
            abort_unless($policy->reviewer_id === $actor->id, 404);
            $this->assertApproval($policy, 'pending');
            if (! in_array($decision, ['approved', 'rejected'], true) || ! hash_equals((string) $policy->binding, $binding)
                || ($decision === 'approved' && ! hash_equals($binding, $this->mapping($org, $seller, $policy, now()->toDateString())))) {
                $this->invalid();
            }
            if ($this->approvals->decideConfiguration($org, $actor, (int) $policy->approval_id, $binding, $decision) !== $decision) {
                $this->invalid();
            }
            $policy->forceFill(['status' => $decision, 'decided_at' => now()])->save();
            $this->record($org, $actor, $policy, $decision);

            return $policy;
        });
    }

    public function revoke(Organization $org, Membership $actor, int $sellerId, int $id): void
    {
        DB::transaction(function () use ($org, $actor, $sellerId, $id): void {
            Organization::query()->whereKey($org->id)->lockForUpdate()->firstOrFail();
            $this->seller($org, $sellerId);
            $actor = $this->access->lockGlobalPermission($org, $actor, 'finance.manage');
            $policy = $this->policy($org, $sellerId, $id);
            $this->assertApproval($policy, 'approved');
            $policy->forceFill(['status' => 'revoked', 'revoked_at' => now(), 'revoked_by' => $actor->id])->save();
            $this->record($org, $actor, $policy, 'revoked');
        });
    }

    /** Caller holds organization and seller locks in the posting transaction. */
    public function lock(Organization $org, LegalEntitySummary $seller, int $id, int $activationId, string $issueDate): OrderReceivablePolicy
    {
        $policy = $this->policy($org, $seller->id, $id);
        $this->assertApproval($policy, 'approved');
        if ($policy->activation_id !== $activationId || $policy->decided_at === null || $policy->decided_at->isFuture() || $policy->revoked_at !== null
            || ! hash_equals((string) $policy->binding, $this->mapping($org, $seller, $policy, $issueDate))) {
            $this->invalid();
        }

        return $policy;
    }

    private function mapping(Organization $org, LegalEntitySummary $seller, OrderReceivablePolicy $policy, string $date): string
    {
        $treatment = DB::table('reviewed_invoice_tax_activations as a')->join('invoice_tax_policy_versions as v', fn ($j) => $j->on('v.organization_id', '=', 'a.organization_id')->on('v.legal_entity_id', '=', 'a.legal_entity_id')->on('v.id', '=', 'a.version_id'))
            ->where('a.organization_id', $org->id)->where('a.legal_entity_id', $seller->id)->where('a.id', $policy->activation_id)->value('v.treatment');
        if (DB::getDriverName() !== 'pgsql' || $seller->status !== 'active' || $seller->currency !== $policy->currency || ! is_string($treatment)
            || ($authority = $this->tax->current($org, $seller, $date, $treatment, $policy->activation_id)) === null) {
            $this->invalid();
        }
        $ids = array_values(array_filter([$policy->receivable_account_id, $policy->revenue_account_id, $policy->tax_account_id]));
        $accounts = LedgerAccount::query()->ofEntity($org->id, $seller->id)->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $expected = [$policy->receivable_account_id => ['receivable', 'asset', 'debit'], $policy->revenue_account_id => ['sales', 'income', 'credit']];
        if ($policy->tax_account_id !== null) {
            $expected[$policy->tax_account_id] = ['vat_collected', 'liability', 'credit'];
        }
        if (count($expected) !== count($ids) || $accounts->count() !== count($ids) || (bccomp($authority['rate'], '0', 4) > 0 && $policy->tax_account_id === null)) {
            $this->invalid();
        }
        foreach ($expected as $id => $roles) {
            $account = $accounts->get($id);
            if ($account === null || ! $account->active || ! $account->postable || [$account->role, $account->category, $account->normal_side] !== $roles) {
                $this->invalid();
            }
        }

        return hash('sha256', json_encode(['order_receivable_policy_v1', $policy->organization_id, $policy->legal_entity_id, $policy->activation_id, $policy->version, $policy->currency, $policy->author_id, $policy->reviewer_id, $expected, $authority], JSON_THROW_ON_ERROR));
    }

    private function seller(Organization $org, int $id): LegalEntitySummary
    {
        $seller = $this->entities->lock($org->id, $id);
        abort_if($seller === null, 404);

        return $seller;
    }

    private function policy(Organization $org, int $sellerId, int $id): OrderReceivablePolicy
    {
        return OrderReceivablePolicy::query()->where('organization_id', $org->id)->where('legal_entity_id', $sellerId)->whereKey($id)->lockForUpdate()->firstOrFail();
    }

    private function assertApproval(OrderReceivablePolicy $policy, string $status): void
    {
        $approval = $policy->approval_id !== null && $policy->binding !== null ? $this->approvals->configurationState($policy->organization_id, $policy->approval_id, $policy->binding) : null;
        if ($policy->status !== $status || $approval === null || $approval['status'] !== $status || $approval['requesterId'] !== $policy->author_id || $approval['reviewerId'] !== $policy->reviewer_id || ($status === 'approved' && $approval['decidedAt'] === null)) {
            $this->invalid();
        }
    }

    private function record(Organization $org, Membership $actor, OrderReceivablePolicy $policy, string $event): void
    {
        $this->audit->record($org, $actor, 'finance.order_receivable_policy.'.$event, 'order_receivable_policy', $policy->id, ['seller_id' => $policy->legal_entity_id, 'activation_id' => $policy->activation_id, 'version' => $policy->version]);
    }

    private function invalid(): never
    {
        throw ValidationException::withMessages(['policy' => __('Review the seller’s receivable, revenue and tax accounts before posting an order invoice.')]);
    }
}
