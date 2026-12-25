<?php

namespace Modules\Finance\Services;

use App\Contracts\Access\Approvals;
use App\Contracts\Access\LegalEntities;
use App\Contracts\Access\LegalEntitySummary;
use App\Contracts\Commerce\CheckoutConfigurationIdentity;
use App\Contracts\Commerce\CheckoutContext;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Models\LedgerAccount;
use Modules\Finance\Models\ProviderClearingPolicyVersion;

/** The staff register projects masked metadata, with no transport, credential or payment evidence. */
final class ProviderClearingRegister
{
    public function __construct(
        private readonly LegalEntities $entities,
        private readonly CheckoutConfigurationIdentity $configuration,
        private readonly ProviderClearingEvidence $evidence,
        private readonly Approvals $approvals,
    ) {}

    public function entity(Organization $org, int $id): LegalEntitySummary
    {
        return $this->entities->find($org->id, $id) ?? abort(404);
    }

    public function lockedEntity(Organization $org, int $id): LegalEntitySummary
    {
        return $this->entities->lock($org->id, $id) ?? abort(404);
    }

    /** @return array<string,mixed> */
    public function workspace(Organization $org, Membership $actor, LegalEntitySummary $seller, bool $canReview, int $before): array
    {
        $versions = ProviderClearingPolicyVersion::query()->where('organization_id', $org->id)->where('legal_entity_id', $seller->id)
            ->when($before > 0, fn ($q) => $q->where('id', '<', $before))->orderByDesc('id')->limit(26)->get();
        $visible = $versions->take(25);
        $ids = $visible->flatMap(static fn (ProviderClearingPolicyVersion $v): array => [$v->clearing_account_id, $v->receivable_account_id])->unique()->all();
        $accounts = LedgerAccount::query()->ofEntity($org->id, $seller->id)->whereIn('id', $ids)->get()->keyBy('id');
        $names = $this->memberNames($org->id, $visible->flatMap(static fn (ProviderClearingPolicyVersion $v): array => [$v->author_id, $v->reviewer_id])->unique()->all());
        $rows = $visible->map(fn (ProviderClearingPolicyVersion $v): array => $this->row($v, $accounts->get($v->clearing_account_id), $accounts->get($v->receivable_account_id), $actor, $canReview, $names))->values()->all();

        return ['rows' => $rows, 'next' => $versions->count() > 25 ? $visible->last()?->id : null,
            'contextAvailable' => $this->context($seller) !== null, 'currency' => $seller->currency];
    }

    /** @return array<string,mixed> */
    public function options(Organization $org, Membership $actor, LegalEntitySummary $seller, string $accountSearch, string $reviewerSearch): array
    {
        $context = $this->context($seller);
        if ($context === null) {
            return ['context' => null, 'latest' => null, 'pending' => false, 'clearingAccounts' => [], 'receivable' => null, 'reviewers' => []];
        }
        $last = ProviderClearingPolicyVersion::query()->where('organization_id', $org->id)->where('legal_entity_id', $seller->id)
            ->where('provider', $context->provider)->where('merchant', $context->merchant)->where('mode', $context->mode)->where('currency', $seller->currency)->latest('version')->first();

        return ['context' => ['provider' => $context->provider, 'merchantMasked' => self::mask($context->merchant), 'mode' => $context->mode, 'currency' => $seller->currency,
            'fingerprint' => self::fingerprint($org, $seller, $context)], 'latest' => $last?->id, 'pending' => $last?->status === 'pending',
            'reviewers' => $this->approvals->configurationReviewers($org->id, $actor->user_id, $actor->user_id, $reviewerSearch, 40)]
            + $this->evidence->choices($org->id, $seller, $accountSearch);
    }

    public function resolve(Organization $org, LegalEntitySummary $seller, string $fingerprint): CheckoutContext
    {
        $context = $this->context($seller);
        if ($context === null || ! hash_equals(self::fingerprint($org, $seller, $context), $fingerprint)) {
            throw ValidationException::withMessages(['policy' => __('The configured payment identity has changed. Open a new review request.')]);
        }

        return $context;
    }

    /** @return array<string,mixed> */
    public function protectedReview(ProviderClearingPolicyVersion $version, Membership $actor): array
    {
        $accounts = LedgerAccount::query()->ofEntity($version->organization_id, $version->legal_entity_id)
            ->whereIn('id', [$version->clearing_account_id, $version->receivable_account_id])->get()->keyBy('id');

        return ['row' => $this->row($version, $accounts->get($version->clearing_account_id), $accounts->get($version->receivable_account_id), $actor, true, $this->memberNames($version->organization_id, [$version->author_id, $version->reviewer_id])), 'binding' => $version->binding];
    }

    private function context(LegalEntitySummary $seller): ?CheckoutContext
    {
        $context = $this->configuration->forCurrency($seller->currency);

        return $seller->status === 'active' && $context !== null && ProviderClearingEvidence::validContext($context) ? $context : null;
    }

    private static function fingerprint(Organization $org, LegalEntitySummary $seller, CheckoutContext $context): string
    {
        return hash_hmac('sha256', json_encode([$org->id, $seller->id, $seller->currency, $context->provider, $context->merchant, $context->mode], JSON_THROW_ON_ERROR), (string) config('app.key'));
    }

    private static function mask(string $merchant): string
    {
        // A suffix helps distinguish configured identities without projecting raw identifiers.
        return '••••'.substr($merchant, -min(4, max(0, strlen($merchant) - 1)));
    }

    /** @param array<int,int> $ids
     * @return array<int,string>
     */
    private function memberNames(int $orgId, array $ids): array
    {
        return Membership::query()->where('organization_id', $orgId)->whereIn('id', $ids)->with('user:id,name')->get()
            ->mapWithKeys(static fn (Membership $member): array => [$member->id => $member->user->name])->all();
    }

    /** @param array<int,string> $names
     * @return array<string,mixed>
     */
    private function row(ProviderClearingPolicyVersion $v, ?LedgerAccount $clearing, ?LedgerAccount $receivable, Membership $actor, bool $canReview, array $names): array
    {
        $account = static fn (?LedgerAccount $a): ?array => $a === null ? null : ['id' => $a->id, 'code' => $a->code, 'name' => $a->display_name ?? $a->name];

        return ['id' => $v->id, 'version' => $v->version, 'provider' => $v->provider, 'merchantMasked' => self::mask($v->merchant), 'mode' => $v->mode, 'currency' => $v->currency,
            'clearing' => $account($clearing), 'receivable' => $account($receivable), 'effectiveFrom' => $v->effective_from->toDateString(), 'effectiveTo' => $v->effective_to?->toDateString(),
            'authorName' => $names[$v->author_id] ?? '', 'reviewerName' => $names[$v->reviewer_id] ?? '',
            'status' => $v->status, 'decidedAt' => $v->decided_at?->toIso8601String(), 'revokedAt' => $v->revoked_at?->toIso8601String(),
            'canReview' => $canReview && $v->reviewer_id === $actor->id && $v->status === 'pending', 'canRevoke' => $v->status === 'approved'];
    }
}
