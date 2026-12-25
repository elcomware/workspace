<?php

namespace Modules\Finance\Services;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\Approvals;
use App\Contracts\Access\AuditTrail;
use App\Contracts\Access\ConfigurationApproval;
use App\Contracts\Access\LegalEntities;
use App\Contracts\Commerce\CheckoutConfigurationIdentity;
use App\Contracts\Commerce\CheckoutContext;
use App\Contracts\Finance\ProviderClearingPolicies;
use App\Contracts\Sales\AcceptedOrders;
use App\Contracts\Sales\AcceptedOrderSnapshot;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;
use Modules\Finance\Models\AutomaticCheckoutPolicy;
use Modules\Finance\Models\OrderReceivablePolicy;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Exact commercial scope reviewed once, not individual buyer approval. No transport or invoice mutation. */
final class AutomaticCheckoutPolicies
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly Approvals $approvals,
        private readonly AuditTrail $audit,
        private readonly LegalEntities $entities,
        private readonly AcceptedOrders $orders,
        private readonly OrderReceivablePolicies $income,
        private readonly ReviewedInvoiceApplicationPolicy $tax,
        private readonly ProviderClearingPolicies $clearing,
        private readonly CheckoutConfigurationIdentity $configuration,
    ) {}

    public function submit(Organization $org, Membership $actor, int $sourceOrderId, int $incomePolicyId, int $clearingPolicyId, string $from, string $to, int $dueDays, string $locale, int $reviewerId, ?int $expectedLatest): AutomaticCheckoutPolicy
    {
        return DB::transaction(function () use ($org, $actor, $sourceOrderId, $incomePolicyId, $clearingPolicyId, $from, $to, $dueDays, $locale, $reviewerId, $expectedLatest): AutomaticCheckoutPolicy {
            Organization::query()->whereKey($org->id)->lockForUpdate()->firstOrFail();
            $actor = $this->access->lockGlobalPermission($org, $actor, 'finance.manage');
            $order = $this->orders->find($org->id, $sourceOrderId);
            if ($order === null || ! OrderIncomeScope::supportsAutomatic($order) || ! self::validDate($from) || ! self::validDate($to) || $from > $to || $to < now()->toDateString()
                || $dueDays < 0 || $dueDays > 365 || ! in_array($locale, ['en', 'fr'], true)) {
                $this->invalid();
            }
            $reviewer = Membership::query()->where('organization_id', $org->id)->whereKey($reviewerId)->first();
            if ($reviewer === null || $reviewer->user_id === $actor->user_id || ! in_array($reviewerId, array_column($this->approvals->configurationReviewers($org->id, $actor->user_id, $actor->user_id, onlyId: $reviewerId), 'id'), true)) {
                $this->invalid();
            }
            $this->access->lockGlobalPermission($org, $reviewer, 'finance.manage');
            $scope = OrderIncomeScope::key($order);
            $previous = AutomaticCheckoutPolicy::query()->where('organization_id', $org->id)->where('legal_entity_id', $order->sellerId)
                ->where('scope_key', $scope)->latest('version')->lockForUpdate()->first();
            if ($previous?->id !== $expectedLatest || in_array($previous?->status, ['pending', 'approved'], true)) {
                $this->invalid();
            }
            $income = OrderReceivablePolicy::query()->where('organization_id', $org->id)->where('legal_entity_id', $order->sellerId)->whereKey($incomePolicyId)->first();
            $context = $this->configuration->forCurrency($order->currency);
            if ($income === null || $context === null || $context->mode !== 'sandbox') {
                $this->invalid();
            }
            $policy = AutomaticCheckoutPolicy::query()->create([
                'organization_id' => $org->id, 'legal_entity_id' => $order->sellerId, 'scope_key' => $scope, 'source_order_id' => $order->orderId,
                'currency' => $order->currency, 'version' => ($previous->version ?? 0) + 1, 'predecessor_id' => $previous?->id,
                'income_policy_id' => $incomePolicyId, 'clearing_policy_id' => $clearingPolicyId, 'activation_id' => $income->activation_id,
                'provider' => $context->provider, 'merchant' => $context->merchant, 'mode' => $context->mode,
                'effective_from' => $from, 'effective_to' => $to, 'due_days' => $dueDays, 'locale' => $locale,
                'author_id' => $actor->id, 'reviewer_id' => $reviewer->id, 'status' => 'pending',
            ]);
            $binding = $this->binding($org, $policy, $order);
            $approval = $this->approvals->openConfiguration($org, $actor, $reviewerId, new ConfigurationApproval($binding, $actor->user_id));
            $policy->forceFill(['binding' => $binding, 'approval_id' => $approval])->save();
            $this->record($org, $actor, $policy, 'submitted');

            return $policy;
        });
    }

    /** @return array{policy:AutomaticCheckoutPolicy,canApprove:bool} */
    public function review(Organization $org, Membership $actor, int $id): array
    {
        return DB::transaction(function () use ($org, $actor, $id): array {
            Organization::query()->whereKey($org->id)->lockForUpdate()->firstOrFail();
            $actor = $this->access->lockGlobalPermission($org, $actor, 'access.manage');
            $this->access->lockGlobalPermission($org, $actor, 'finance.manage');
            $policy = $this->policy($org, $id);
            abort_unless($policy->reviewer_id === $actor->id, 404);
            $this->assertApproval($policy, 'pending');
            $order = $this->orders->find($org->id, $policy->source_order_id);
            try {
                $canApprove = $order !== null && hash_equals((string) $policy->binding, $this->binding($org, $policy, $order));
            } catch (ValidationException|HttpException) {
                $canApprove = false;
            }
            $this->record($org, $actor, $policy, 'opened');

            return ['policy' => $policy, 'canApprove' => $canApprove];
        });
    }

    public function decide(Organization $org, Membership $actor, int $id, string $binding, string $decision): AutomaticCheckoutPolicy
    {
        return DB::transaction(function () use ($org, $actor, $id, $binding, $decision): AutomaticCheckoutPolicy {
            Organization::query()->whereKey($org->id)->lockForUpdate()->firstOrFail();
            $actor = $this->access->lockGlobalPermission($org, $actor, 'access.manage');
            $this->access->lockGlobalPermission($org, $actor, 'finance.manage');
            $policy = $this->policy($org, $id);
            abort_unless($policy->reviewer_id === $actor->id, 404);
            $this->assertApproval($policy, 'pending');
            if (! in_array($decision, ['approved', 'rejected'], true) || ! hash_equals((string) $policy->binding, $binding)) {
                $this->invalid();
            }
            if ($decision === 'approved') {
                $order = $this->orders->find($org->id, $policy->source_order_id);
                if ($order === null || ! hash_equals($binding, $this->binding($org, $policy, $order))) {
                    $this->invalid();
                }
            }
            if ($this->approvals->decideConfiguration($org, $actor, (int) $policy->approval_id, $binding, $decision) !== $decision) {
                $this->invalid();
            }
            $policy->forceFill(['status' => $decision, 'decided_at' => now()])->save();
            $this->record($org, $actor, $policy, $decision);

            return $policy;
        });
    }

    public function revoke(Organization $org, Membership $actor, int $id): void
    {
        DB::transaction(function () use ($org, $actor, $id): void {
            Organization::query()->whereKey($org->id)->lockForUpdate()->firstOrFail();
            $actor = $this->access->lockGlobalPermission($org, $actor, 'finance.manage');
            $policy = $this->policy($org, $id);
            $this->assertApproval($policy, 'approved');
            $policy->forceFill(['status' => 'revoked', 'revoked_at' => now(), 'revoked_by' => $actor->id])->save();
            $this->record($org, $actor, $policy, 'revoked');
        });
    }

    /** Caller owns the organization transaction. Authority is independently re-read even after a prior approval. */
    public function lockForOrder(Organization $org, AcceptedOrderSnapshot $order): ?AutomaticCheckoutPolicy
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Automatic checkout policy requires a caller-owned transaction.');
        }
        if (DB::getDriverName() !== 'pgsql' || config('finance-hosted-checkout.automatic_preparation_enabled') !== true || $order->organizationId !== $org->id || ! OrderIncomeScope::supportsAutomatic($order)) {
            return null;
        }
        Organization::query()->whereKey($org->id)->lockForUpdate()->firstOrFail();
        $canonical = $this->orders->find($org->id, $order->orderId);
        if ($canonical === null || $canonical != $order) {
            return null;
        }
        $today = now()->toDateString();
        $policy = AutomaticCheckoutPolicy::query()->where('organization_id', $org->id)->where('legal_entity_id', $order->sellerId)
            ->where('scope_key', OrderIncomeScope::key($order))->where('status', 'approved')->whereNull('revoked_at')
            ->where('effective_from', '<=', $today)->where('effective_to', '>=', $today)->lockForUpdate()->first();
        if ($policy === null || $policy->decided_at === null || $policy->decided_at->isFuture()) {
            return null;
        }
        try {
            $this->assertApproval($policy, 'approved');

            return hash_equals((string) $policy->binding, $this->binding($org, $policy, $order)) ? $policy : null;
        } catch (ValidationException|HttpException) {
            return null;
        }
    }

    private function binding(Organization $org, AutomaticCheckoutPolicy $policy, AcceptedOrderSnapshot $order): string
    {
        $seller = $this->entities->lock($org->id, $order->sellerId);
        $context = new CheckoutContext($policy->provider, $policy->merchant, $policy->mode);
        $source = $this->orders->find($org->id, $policy->source_order_id);
        if (DB::getDriverName() !== 'pgsql' || ! OrderIncomeScope::supportsAutomatic($order) || $order->organizationId !== $org->id || $policy->organization_id !== $org->id
            || $policy->legal_entity_id !== $order->sellerId || $policy->currency !== $order->currency || $seller === null || $seller->status !== 'active' || $seller->currency !== $order->currency
            || $source === null || ! OrderIncomeScope::supportsAutomatic($source) || ! hash_equals($policy->scope_key, OrderIncomeScope::key($source)) || ! hash_equals($policy->scope_key, OrderIncomeScope::key($order))
            || $context->mode !== 'sandbox' || $context != $this->configuration->forCurrency($order->currency)) {
            $this->invalid();
        }
        $day = now()->toDateString();
        $income = $this->income->lock($org, $seller, $policy->income_policy_id, $policy->activation_id, $day, $order);
        $treatment = DB::table('reviewed_invoice_tax_activations as a')->join('invoice_tax_policy_versions as v', fn ($j) => $j->on('v.organization_id', '=', 'a.organization_id')->on('v.legal_entity_id', '=', 'a.legal_entity_id')->on('v.id', '=', 'a.version_id'))
            ->where('a.organization_id', $org->id)->where('a.legal_entity_id', $seller->id)->where('a.id', $policy->activation_id)->value('v.treatment');
        $tax = is_string($treatment) ? $this->tax->current($org, $seller, $day, $treatment, $policy->activation_id) : null;
        $clearing = $this->clearing->lock($org->id, $seller->id, $order->currency, $context, now()->utc()->format('Y-m-d\TH:i:sP'));
        $from = $policy->effective_from->toDateString();
        $to = $policy->effective_to->toDateString();
        if ($tax === null || $tax['sourceReference'] !== $order->taxPolicy || $tax['rate'] !== $order->taxRate || $tax['mode'] !== 'half_up' || $tax['scale'] !== $order->minorUnits
            || $from < $tax['fiscalStart'] || $to > $tax['fiscalEnd'] || $clearing === null || $clearing->id !== $policy->clearing_policy_id || $clearing->receivableAccountId !== $income->receivable_account_id
            || $from < $clearing->effectiveFrom || ($clearing->effectiveTo !== null && $to > $clearing->effectiveTo)) {
            $this->invalid();
        }
        $taxWindow = DB::table('reviewed_invoice_tax_activations')->where('organization_id', $org->id)->where('legal_entity_id', $seller->id)->where('id', $policy->activation_id)->first(['starts_on', 'ends_on']);
        if ($taxWindow === null || $from < $taxWindow->starts_on || $to > $taxWindow->ends_on) {
            $this->invalid();
        }

        return hash('sha256', json_encode(['automatic_checkout_policy_v1', $policy->organization_id, $policy->legal_entity_id, $policy->scope_key, $policy->source_order_id,
            $policy->currency, $policy->version, $policy->predecessor_id, $policy->income_policy_id, $income->binding, $policy->activation_id, $tax,
            $policy->clearing_policy_id, $clearing->version, $clearing->approvalId, $clearing->clearingAccountId, $clearing->receivableAccountId, $clearing->effectiveFrom, $clearing->effectiveTo,
            $context, $from, $to, $policy->due_days, $policy->locale, $policy->author_id, $policy->reviewer_id], JSON_THROW_ON_ERROR));
    }

    private function policy(Organization $org, int $id): AutomaticCheckoutPolicy
    {
        return AutomaticCheckoutPolicy::query()->where('organization_id', $org->id)->whereKey($id)->lockForUpdate()->firstOrFail();
    }

    private function assertApproval(AutomaticCheckoutPolicy $policy, string $status): void
    {
        $approval = $policy->approval_id !== null && $policy->binding !== null ? $this->approvals->configurationState($policy->organization_id, $policy->approval_id, $policy->binding) : null;
        if ($policy->status !== $status || $approval === null || $approval['status'] !== $status || $approval['requesterId'] !== $policy->author_id || $approval['reviewerId'] !== $policy->reviewer_id || ($status === 'approved' && $approval['decidedAt'] === null)) {
            $this->invalid();
        }
    }

    private function record(Organization $org, Membership $actor, AutomaticCheckoutPolicy $policy, string $event): void
    {
        $this->audit->record($org, $actor, 'finance.automatic_checkout_policy.'.$event, 'automatic_checkout_policy', $policy->id, ['seller_id' => $policy->legal_entity_id, 'scope' => $policy->scope_key, 'version' => $policy->version]);
    }

    private static function validDate(string $date): bool
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date) === 1
            && checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4));
    }

    private function invalid(): never
    {
        throw ValidationException::withMessages(['policy' => __('Automatic checkout requires a current independently reviewed seller policy.')]);
    }
}
