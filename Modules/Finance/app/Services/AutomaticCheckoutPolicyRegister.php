<?php

namespace Modules\Finance\Services;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\Approvals;
use App\Contracts\Access\LegalEntities;
use App\Contracts\Access\LegalEntitySummary;
use App\Contracts\Commerce\CheckoutConfigurationIdentity;
use App\Contracts\Finance\ProviderClearingPolicies;
use App\Contracts\Sales\AcceptedOrderChoices;
use App\Contracts\Sales\AcceptedOrders;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Models\AutomaticCheckoutPolicy;
use Modules\Finance\Models\OrderReceivablePolicy;
use Modules\Finance\Models\ProviderClearingPolicyVersion;

/** Contextual staff projection of reviewed commercial scope. Never enables automatic execution or calls providers. */
final class AutomaticCheckoutPolicyRegister
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly Approvals $approvals,
        private readonly LegalEntities $entities,
        private readonly AcceptedOrders $orders,
        private readonly AcceptedOrderChoices $choices,
        private readonly OrderReceivablePolicies $income,
        private readonly ReviewedInvoiceApplicationPolicy $tax,
        private readonly ProviderClearingPolicies $clearing,
        private readonly CheckoutConfigurationIdentity $configuration,
    ) {}

    public function entity(Organization $org, int $id): LegalEntitySummary
    {
        return $this->entities->find($org->id, $id) ?? abort(404);
    }

    /** @return array<string,mixed> */
    public function page(Organization $org, Membership $actor, int $sellerId, int $before): array
    {
        $seller = $this->entity($org, $sellerId);
        $records = AutomaticCheckoutPolicy::query()->where('organization_id', $org->id)->where('legal_entity_id', $seller->id)
            ->when($before > 0, fn ($q) => $q->where('id', '<', $before))->orderByDesc('id')->limit(26)->get();
        $rows = $records->take(25);

        return ['rows' => $this->rows($org, $seller, $actor, $rows), 'next' => $records->count() > 25 ? $rows->last()?->id : null,
            'executionEnabled' => config('finance-hosted-checkout.automatic_preparation_enabled') === true,
            'available' => DB::getDriverName() === 'pgsql' && $seller->status === 'active', 'currency' => $seller->currency];
    }

    /** Exact approved mapping, source publication, and current sandbox clearing witness. No client-provided source IDs.
     *
     * @return array<string,mixed>
     */
    public function options(Organization $org, Membership $actor, int $sellerId, int $mappingId, string $reviewerSearch = ''): array
    {
        return DB::transaction(function () use ($org, $actor, $sellerId, $mappingId, $reviewerSearch): array {
            Organization::query()->whereKey($org->id)->lockForUpdate()->firstOrFail();
            $actor = $this->access->lockGlobalPermission($org, $actor, 'finance.manage');
            $seller = $this->entities->lock($org->id, $sellerId) ?? abort(404);
            $mapping = OrderReceivablePolicy::query()->where('organization_id', $org->id)->where('legal_entity_id', $seller->id)->whereKey($mappingId)->firstOrFail();
            $order = $mapping->scope_source_order_id === null ? null : $this->orders->find($org->id, $mapping->scope_source_order_id);
            $context = $this->configuration->forCurrency($seller->currency);
            if (DB::getDriverName() !== 'pgsql' || $seller->status !== 'active' || $order === null || ! OrderIncomeScope::supportsAutomatic($order) || ! OrderIncomeScope::matches($mapping, $order)
                || $context === null || $context->mode !== 'sandbox') {
                $this->invalid();
            }
            $day = now()->toDateString();
            $mapping = $this->income->lock($org, $seller, $mappingId, $mapping->activation_id, $day, $order);
            $activation = DB::table('reviewed_invoice_tax_activations as a')->join('invoice_tax_policy_versions as v', fn ($j) => $j->on('v.organization_id', 'a.organization_id')->on('v.legal_entity_id', 'a.legal_entity_id')->on('v.id', 'a.version_id'))
                ->where('a.organization_id', $org->id)->where('a.legal_entity_id', $seller->id)->where('a.id', $mapping->activation_id)->first(['v.treatment', 'a.starts_on', 'a.ends_on']);
            $tax = $activation === null ? null : $this->tax->current($org, $seller, $day, (string) $activation->treatment, $mapping->activation_id);
            $clearing = $this->clearing->lock($org->id, $seller->id, $seller->currency, $context, now()->utc()->format('Y-m-d\TH:i:sP'));
            if ($tax === null || $tax['sourceReference'] !== $order->taxPolicy || $tax['rate'] !== $order->taxRate || $tax['mode'] !== 'half_up' || $tax['scale'] !== $order->minorUnits
                || $clearing === null || $clearing->receivableAccountId !== $mapping->receivable_account_id) {
                $this->invalid();
            }
            $starts = max($day, $tax['fiscalStart'], (string) $activation->starts_on, $clearing->effectiveFrom);
            $ends = min($tax['fiscalEnd'], (string) $activation->ends_on, $clearing->effectiveTo ?? $tax['fiscalEnd']);
            if ($starts > $ends) {
                $this->invalid();
            }
            $last = AutomaticCheckoutPolicy::query()->where('organization_id', $org->id)->where('legal_entity_id', $seller->id)->where('scope_key', OrderIncomeScope::key($order))->latest('version')->first();
            // The positive global finance permission witness also accepts global access.manage,
            // matching the existing protected configuration reviewer authority.
            $reviewers = $this->approvals->configurationReviewers($org->id, $actor->user_id, $actor->user_id, $reviewerSearch, 25);

            return ['source' => ['id' => $order->orderId, 'reference' => $order->reference, 'offerCode' => $order->offerCode, 'titleEn' => $order->titleEn, 'titleFr' => $order->titleFr,
                'publication' => substr($order->publicationHash, 0, 12), 'purchasePolicyId' => $order->purchasePolicyId, 'currency' => $order->currency, 'fulfilment' => $order->fulfilment],
                'seller' => $seller->name, 'income' => ['id' => $mapping->id, 'version' => $mapping->version], 'tax' => ['activationId' => $mapping->activation_id, 'source' => $tax['sourceReference'], 'rate' => $tax['rate']],
                'clearing' => ['id' => $clearing->id, 'version' => $clearing->version, 'provider' => $context->provider, 'mode' => $context->mode],
                'starts' => $starts, 'ends' => $ends, 'latest' => $last?->id, 'blocked' => in_array($last?->status, ['pending', 'approved'], true), 'reviewers' => $reviewers];
        });
    }

    public function explicit(Organization $org, int $sellerId, int $id): void
    {
        abort_unless(AutomaticCheckoutPolicy::query()->where('organization_id', $org->id)->where('legal_entity_id', $sellerId)->whereKey($id)->exists(), 404);
    }

    /** @return array<string,mixed> */
    public function reviewProjection(Organization $org, Membership $actor, AutomaticCheckoutPolicy $policy, bool $canApprove): array
    {
        $seller = $this->entity($org, $policy->legal_entity_id);
        $source = $this->orders->find($org->id, $policy->source_order_id);

        return ['row' => $this->rows($org, $seller, $actor, new Collection([$policy]))[0],
            'source' => $source === null ? null : ['titleEn' => $source->titleEn, 'titleFr' => $source->titleFr, 'offerCode' => $source->offerCode],
            'canApprove' => $canApprove];
    }

    /** @param Collection<int,AutomaticCheckoutPolicy> $policies
     * @return list<array<string,mixed>>
     */
    private function rows(Organization $org, LegalEntitySummary $seller, Membership $actor, Collection $policies): array
    {
        $sources = $this->choices->byIds($org->id, array_values(array_map('intval', $policies->pluck('source_order_id')->unique()->all())));
        $income = OrderReceivablePolicy::query()->where('organization_id', $org->id)->where('legal_entity_id', $seller->id)->whereIn('id', $policies->pluck('income_policy_id')->unique()->all())->get()->keyBy('id');
        $clearing = ProviderClearingPolicyVersion::query()->where('organization_id', $org->id)->where('legal_entity_id', $seller->id)->whereIn('id', $policies->pluck('clearing_policy_id')->unique()->all())->get()->keyBy('id');
        $names = Membership::query()->where('organization_id', $org->id)->whereIn('id', $policies->flatMap(fn (AutomaticCheckoutPolicy $p): array => [$p->author_id, $p->reviewer_id])->unique()->all())->with('user:id,name')->get()->mapWithKeys(fn (Membership $m): array => [$m->id => $m->user->name])->all();
        $canReview = in_array('access.manage', $this->access->effectivePermissionCodes($actor), true);

        return array_values($policies->map(function (AutomaticCheckoutPolicy $p) use ($sources, $income, $clearing, $names, $canReview, $actor, $seller): array {
            $mapping = $income->get($p->income_policy_id);
            $provider = $clearing->get($p->clearing_policy_id);

            return ['id' => $p->id, 'version' => $p->version, 'seller' => $seller->name, 'orderReference' => $sources[$p->source_order_id]->reference ?? null,
                'publication' => $mapping?->commercial_publication_hash === null ? null : substr($mapping->commercial_publication_hash, 0, 12),
                'incomeVersion' => $mapping?->version, 'clearingVersion' => $provider?->version, 'activationId' => $p->activation_id, 'provider' => $p->provider, 'mode' => $p->mode, 'currency' => $p->currency,
                'from' => $p->effective_from->toDateString(), 'to' => $p->effective_to->toDateString(), 'dueDays' => $p->due_days, 'locale' => $p->locale, 'status' => $p->status,
                'author' => $names[$p->author_id] ?? '', 'reviewer' => $names[$p->reviewer_id] ?? '', 'decidedAt' => $p->decided_at?->toIso8601String(),
                'canReview' => $canReview && $p->status === 'pending' && $p->reviewer_id === $actor->id, 'canRevoke' => $p->status === 'approved'];
        })->values()->all());
    }

    private function invalid(): never
    {
        throw ValidationException::withMessages(['policy' => __('Automatic checkout requires a current independently reviewed seller policy.')]);
    }
}
