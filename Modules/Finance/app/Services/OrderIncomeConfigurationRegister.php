<?php

namespace Modules\Finance\Services;

use App\Contracts\Access\Approvals;
use App\Contracts\Access\LegalEntities;
use App\Contracts\Access\LegalEntitySummary;
use App\Contracts\Sales\AcceptedOrderChoices;
use App\Contracts\Sales\AcceptedOrders;
use App\Contracts\Sales\AcceptedOrderSnapshot;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Models\LedgerAccount;
use Modules\Finance\Models\OrderReceivablePolicy;

/** Staff presentation of exact accepted commercial scope and reviewed fiscal activation. Never a posting or activation service. */
final class OrderIncomeConfigurationRegister
{
    public function __construct(
        private readonly LegalEntities $entities,
        private readonly AcceptedOrders $orders,
        private readonly AcceptedOrderChoices $choices,
        private readonly ReviewedInvoiceApplicationPolicy $tax,
        private readonly Approvals $approvals,
    ) {}

    public function entity(Organization $org, int $id, bool $lock = false): LegalEntitySummary
    {
        return ($lock ? $this->entities->lock($org->id, $id) : $this->entities->find($org->id, $id)) ?? abort(404);
    }

    /** @return array<string,mixed> */
    public function page(Organization $org, Membership $actor, LegalEntitySummary $seller, bool $canReview, int $before): array
    {
        $records = OrderReceivablePolicy::query()->where('organization_id', $org->id)->where('legal_entity_id', $seller->id)
            ->when($before > 0, fn ($q) => $q->where('id', '<', $before))->orderByDesc('id')->limit(26)->get();
        $rows = $records->take(25);

        return ['rows' => $this->rows($org, $seller, $actor, $rows, $canReview), 'next' => $records->count() > 25 ? $rows->last()?->id : null,
            'currency' => $seller->currency, 'available' => DB::getDriverName() === 'pgsql' && $seller->status === 'active'];
    }

    /** @return list<array{id:int,reference:string,accountName:string}> */
    public function orderChoices(Organization $org, LegalEntitySummary $seller, string $search): array
    {
        return array_map(static fn ($order): array => ['id' => $order->id, 'reference' => $order->reference, 'accountName' => $order->accountName],
            $this->choices->options($org->id, $search, $seller->id, $seller->currency));
    }

    /** @return array<string,mixed> */
    public function options(Organization $org, Membership $actor, LegalEntitySummary $seller, int $orderId, ?int $activationId, string $accountSearch, string $reviewerSearch): array
    {
        $order = $this->order($org, $seller, $orderId);
        $activations = $this->activations($org, $seller, $order);
        $activation = $activationId === null ? null : ($activations[$activationId] ?? null);
        $last = $activation === null ? null : OrderReceivablePolicy::query()->where('organization_id', $org->id)->where('legal_entity_id', $seller->id)
            ->where('activation_id', $activationId)->where('scope_key', OrderIncomeScope::key($order))->latest('version')->first();
        $accounts = $activation === null ? ['receivableAccounts' => [], 'revenueAccounts' => [], 'taxAccounts' => []] : $this->accounts($org, $seller, $accountSearch);

        return ['order' => ['id' => $order->orderId, 'reference' => $order->reference, 'offerCode' => $order->offerCode, 'titleEn' => $order->titleEn, 'titleFr' => $order->titleFr,
            'policyId' => $order->purchasePolicyId, 'publication' => substr($order->publicationHash, 0, 12), 'origin' => $order->origin, 'fulfilment' => $order->fulfilment, 'currency' => $order->currency],
            'activations' => array_values(array_map(self::activationProjection(...), $activations)), 'selectedActivation' => $activation === null ? null : self::activationProjection($activation),
            'fingerprint' => $activation === null ? null : self::fingerprint($order, $activation), 'latest' => $last?->id,
            'blocked' => in_array($last?->status, ['pending', 'approved'], true), 'requiresTax' => $activation !== null && bccomp($activation['rate'], '0', 4) > 0,
            'reviewers' => $activation === null ? [] : $this->approvals->configurationReviewers($org->id, $actor->user_id, $actor->user_id, $reviewerSearch, 40)] + $accounts;
    }

    /** Re-resolve exact selected order and current fiscal approval inside the caller's organization/seller lock. */
    public function resolve(Organization $org, LegalEntitySummary $seller, int $orderId, int $activationId, string $fingerprint): AcceptedOrderSnapshot
    {
        $order = $this->order($org, $seller, $orderId);
        $activation = $this->activations($org, $seller, $order)[$activationId] ?? null;
        if ($activation === null || ! hash_equals(self::fingerprint($order, $activation), $fingerprint)) {
            throw ValidationException::withMessages(['policy' => __('The accepted order or reviewed tax policy has changed. Choose the current mapping.')]);
        }

        return $order;
    }

    /** @return array<string,mixed> */
    public function protectedReview(Organization $org, LegalEntitySummary $seller, Membership $actor, OrderReceivablePolicy $policy, bool $canApprove): array
    {
        $source = $policy->scope_source_order_id === null ? null : $this->orders->find($org->id, $policy->scope_source_order_id);
        $title = $source !== null && OrderIncomeScope::matches($policy, $source) ? ['titleEn' => $source->titleEn, 'titleFr' => $source->titleFr, 'offerCode' => $source->offerCode] : null;

        return ['row' => $this->rows($org, $seller, $actor, new Collection([$policy]), true)[0], 'source' => $title, 'binding' => $policy->binding, 'canApprove' => $canApprove];
    }

    public function explicit(Organization $org, int $sellerId, int $id): void
    {
        abort_unless(OrderReceivablePolicy::query()->where('organization_id', $org->id)->where('legal_entity_id', $sellerId)->whereKey($id)->where('scope_key', '!=', OrderIncomeScope::LEGACY)->exists(), 404);
    }

    private function order(Organization $org, LegalEntitySummary $seller, int $id): AcceptedOrderSnapshot
    {
        $order = $this->orders->find($org->id, $id);
        abort_unless($order !== null && $order->organizationId === $org->id && $order->sellerId === $seller->id && $order->currency === $seller->currency, 404);

        return $order;
    }

    /** At most one current effective approved activation per known treatment, and only the accepted frozen tax source/rate.
     * @return array<int,array<string,mixed>>
     */
    private function activations(Organization $org, LegalEntitySummary $seller, AcceptedOrderSnapshot $order): array
    {
        if (DB::getDriverName() !== 'pgsql' || $seller->status !== 'active') {
            return [];
        }
        $date = now()->toDateString();
        $rows = DB::table('reviewed_invoice_tax_activations as a')->join('invoice_tax_policy_versions as v', fn ($j) => $j->on('a.organization_id', 'v.organization_id')->on('a.legal_entity_id', 'v.legal_entity_id')->on('a.version_id', 'v.id'))
            ->where('a.organization_id', $org->id)->where('a.legal_entity_id', $seller->id)->whereIn('v.treatment', DraftInvoiceTaxEstimates::TREATMENTS)
            ->where('v.effective_from', '<=', $date)->where('a.starts_on', '<=', $date)->where('a.ends_on', '>=', $date)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('invoice_tax_policy_versions as newer')->whereColumn('newer.organization_id', 'v.organization_id')->whereColumn('newer.legal_entity_id', 'v.legal_entity_id')->whereColumn('newer.treatment', 'v.treatment')->where('newer.effective_from', '<=', $date)
                ->where(fn ($q) => $q->whereColumn('newer.effective_from', '>', 'v.effective_from')->orWhere(fn ($q) => $q->whereColumn('newer.effective_from', 'v.effective_from')->whereColumn('newer.id', '>', 'v.id'))))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('reviewed_invoice_tax_revocations as r')->whereColumn('r.organization_id', 'a.organization_id')->whereColumn('r.legal_entity_id', 'a.legal_entity_id')->whereColumn('r.activation_id', 'a.id'))
            ->orderBy('v.treatment')->limit(4)->get(['a.id', 'v.treatment', 'a.starts_on', 'a.ends_on']);
        $valid = [];
        foreach ($rows as $row) {
            $authority = $this->tax->current($org, $seller, $date, (string) $row->treatment, (int) $row->id);
            if ($authority !== null && $authority['sourceReference'] === $order->taxPolicy && $authority['rate'] === $order->taxRate) {
                $valid[(int) $row->id] = $authority + ['treatment' => (string) $row->treatment, 'startsOn' => (string) $row->starts_on, 'endsOn' => (string) $row->ends_on];
            }
        }

        return $valid;
    }

    /** @param array<string,mixed> $a
     * @return array<string,mixed>
     */
    private static function activationProjection(array $a): array
    {
        return ['id' => $a['activationId'], 'versionId' => $a['versionId'], 'treatment' => $a['treatment'], 'rate' => $a['rate'], 'sourceReference' => $a['sourceReference'], 'sourceRevision' => $a['sourceRevision'],
            'startsOn' => $a['startsOn'], 'endsOn' => $a['endsOn'], 'fiscalStart' => $a['fiscalStart'], 'fiscalEnd' => $a['fiscalEnd']];
    }

    /** @param array<string,mixed> $activation */
    private static function fingerprint(AcceptedOrderSnapshot $order, array $activation): string
    {
        return hash_hmac('sha256', json_encode([OrderIncomeScope::key($order), $order->orderId, $order->acceptedAt, $activation['activationId'], $activation['reviewFingerprint'], $activation['rate'], $activation['sourceReference']], JSON_THROW_ON_ERROR), (string) config('app.key'));
    }

    /** @return array<string,mixed> */
    private function accounts(Organization $org, LegalEntitySummary $seller, string $search): array
    {
        $base = LedgerAccount::query()->ofEntity($org->id, $seller->id)->where('active', true)->where('postable', true);
        $options = static fn ($query): array => array_values($query->orderBy('code')->orderBy('id')->limit(40)->get()->map(self::account(...))->all());
        $revenue = (clone $base)->where('category', 'income')->where('normal_side', 'credit')->where('class', 7)->where('section', 'IS_OPINC')->where(fn ($q) => $q->whereNull('role')->orWhere('role', 'sales'))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('code', 'like', '%'.$search.'%')->orWhereRaw('LOWER(COALESCE(display_name, name)) LIKE ?', ['%'.mb_strtolower($search).'%'])));

        return ['receivableAccounts' => $options((clone $base)->where('category', 'asset')->where('normal_side', 'debit')->where('role', 'receivable')),
            'revenueAccounts' => $options($revenue), 'taxAccounts' => $options((clone $base)->where('category', 'liability')->where('normal_side', 'credit')->where('role', 'vat_collected'))];
    }

    /** @return array{id:int,code:string,name:string}|null */
    private static function account(?LedgerAccount $a): ?array
    {
        return $a === null ? null : ['id' => $a->id, 'code' => $a->code, 'name' => $a->display_name ?? $a->name];
    }

    /** @param Collection<int,OrderReceivablePolicy> $policies
     * @return list<array<string,mixed>>
     */
    private function rows(Organization $org, LegalEntitySummary $seller, Membership $actor, Collection $policies, bool $canReview): array
    {
        $ids = $policies->flatMap(static fn (OrderReceivablePolicy $p): array => array_values(array_filter([$p->receivable_account_id, $p->revenue_account_id, $p->tax_account_id])))->unique()->all();
        $accounts = LedgerAccount::query()->ofEntity($org->id, $seller->id)->whereIn('id', $ids)->get()->keyBy('id');
        $orderIds = array_values(array_unique(array_filter($policies->pluck('scope_source_order_id')->all())));
        $sources = $this->choices->byIds($org->id, $orderIds);
        $people = $policies->flatMap(static fn (OrderReceivablePolicy $p): array => [$p->author_id, $p->reviewer_id])->unique()->all();
        $names = Membership::query()->where('organization_id', $org->id)->whereIn('id', $people)->with('user:id,name')->get()->mapWithKeys(static fn (Membership $m): array => [$m->id => $m->user->name])->all();
        $activations = DB::table('reviewed_invoice_tax_activations as a')->join('invoice_tax_policy_versions as v', fn ($j) => $j->on('a.organization_id', 'v.organization_id')->on('a.legal_entity_id', 'v.legal_entity_id')->on('a.version_id', 'v.id'))
            ->where('a.organization_id', $org->id)->where('a.legal_entity_id', $seller->id)->whereIn('a.id', $policies->pluck('activation_id')->unique()->all())
            ->get(['a.id', 'a.version_id', 'a.starts_on', 'a.ends_on', 'a.fiscal_year_starts_on', 'a.fiscal_year_ends_on', 'v.treatment', 'v.rate', 'v.source_reference'])->keyBy('id');
        $rows = $policies->map(function (OrderReceivablePolicy $p) use ($accounts, $sources, $names, $activations, $actor, $canReview): array {
            $legacy = $p->scope_key === OrderIncomeScope::LEGACY;
            $a = $activations->get($p->activation_id);

            return ['id' => $p->id, 'version' => $p->version, 'legacy' => $legacy, 'sourceOrderId' => $p->scope_source_order_id, 'orderReference' => $sources[$p->scope_source_order_id]->reference ?? null,
                'offerId' => $p->commercial_offer_id, 'purchasePolicyId' => $p->commercial_policy_id, 'publication' => $p->commercial_publication_hash === null ? null : substr($p->commercial_publication_hash, 0, 12),
                'origin' => $p->commercial_origin, 'fulfilment' => $p->commercial_fulfilment, 'currency' => $p->currency, 'status' => $p->status,
                'receivable' => self::account($accounts->get($p->receivable_account_id)), 'revenue' => self::account($accounts->get($p->revenue_account_id)), 'tax' => self::account($accounts->get($p->tax_account_id)),
                'activation' => $a === null ? null : ['id' => (int) $a->id, 'versionId' => (int) $a->version_id, 'treatment' => (string) $a->treatment, 'rate' => (string) $a->rate, 'sourceReference' => (string) $a->source_reference,
                    'startsOn' => (string) $a->starts_on, 'endsOn' => (string) $a->ends_on, 'fiscalStart' => (string) $a->fiscal_year_starts_on, 'fiscalEnd' => (string) $a->fiscal_year_ends_on],
                'authorName' => $names[$p->author_id] ?? '', 'reviewerName' => $names[$p->reviewer_id] ?? '', 'decidedAt' => $p->decided_at?->toIso8601String(), 'revokedAt' => $p->revoked_at?->toIso8601String(),
                'canReview' => ! $legacy && $canReview && $p->status === 'pending' && $p->reviewer_id === $actor->id, 'canRevoke' => ! $legacy && $p->status === 'approved'];
        });

        return array_values($rows->all());
    }
}
