<?php

namespace Modules\Finance\Services;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Contracts\Access\LegalEntities;
use App\Contracts\Access\LegalEntitySummary;
use App\Contracts\Calendar\AccountingYears;
use App\Contracts\Calendar\AccountingYearWindow;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use App\Support\FinancialConfigurationKind;
use App\Support\FinancialConfigurationReviews;
use App\Support\FinancialConfigurationVersion;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Models\Invoice;
use Modules\Finance\Models\InvoiceLine;
use Modules\Finance\Models\InvoiceTaxPolicyVersion;
use stdClass;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class ReviewedDraftInvoiceTaxEstimates
{
    public function __construct(
        private readonly LegalEntities $entities,
        private readonly AccessControl $access,
        private readonly AuditTrail $audit,
        private readonly FinancialConfigurationReviews $reviews,
        private readonly FiscalCalendar $calendar,
        private readonly AccountingYears $years,
    ) {}

    public function blockedReason(): ?string
    {
        if (config('finance-estimates.reviewed_draft_tax_estimates') !== true) {
            return 'disabled';
        }

        return DB::getDriverName() === 'pgsql' ? null : 'requires_postgresql';
    }

    public function manager(Organization $org, Membership $actor, string $permission, bool $lock = false): Membership
    {
        $member = Membership::query()->where('organization_id', $org->id)->whereKey($actor->id)
            ->where('user_id', $actor->user_id)->where('status', 'active')->when($lock, fn ($query) => $query->lockForUpdate())->first();
        $user = $member === null ? null : User::query()->find($member->user_id);
        abort_unless($member !== null && $user !== null && $user->hasVerifiedEmail()
            && $this->access->hasPermission($user, $org, $permission), 403);

        return $member;
    }

    /** @return array<string,mixed> */
    public function policyState(Organization $org, Membership $actor, int $entityId, int $versionId, ?string $calendarDate = null): array
    {
        $this->manager($org, $actor, 'access.manage');
        $entity = $this->entity($org, $entityId);
        $policy = $this->policy($org, $entityId, $versionId);
        $activation = $this->activations($org, $entityId)->where('version_id', $versionId)->first();
        $authority = $this->authority($org, $entity, $policy);
        $blocked = $this->blockedReason();
        $date = $calendarDate ?? max(now()->toDateString(), $policy->effective_from->toDateString());

        return [
            'canActivate' => $entity->status === 'active' && $blocked === null && $activation === null && $authority !== null
                && ! in_array($actor->user_id, [$authority['authorUserId'], $authority['requesterUserId']], true)
                && ($policy->effective_to === null || $policy->effective_to->toDateString() >= now()->toDateString()),
            'reason' => $blocked,
            'fiscalYear' => $this->calendar->window($org->id, $entityId, $date, $entity->fiscalYearStartMonth),
            'activation' => $activation === null ? null : $this->activationState($org, $entityId, $activation),
        ];
    }

    /** @return array<string,mixed> */
    public function activate(Organization $org, Membership $actor, int $entityId, int $versionId, string $start, string $end): array
    {
        return DB::transaction(function () use ($org, $actor, $entityId, $versionId, $start, $end): array {
            $entity = $this->entity($org, $entityId, true);
            $actor = $this->manager($org, $actor, 'access.manage', true);
            $policy = $this->policy($org, $entityId, $versionId);
            self::requireActiveEntity($entity);
            $this->requireEnabled();
            $authority = $this->authority($org, $entity, $policy);
            if ($authority === null || in_array($actor->user_id, [$authority['authorUserId'], $authority['requesterUserId']], true)) {
                throw ValidationException::withMessages(['review' => __('An exact independent approval and a separate activator are required.')]);
            }
            if ($start < now()->toDateString() || $start < $policy->effective_from->toDateString() || $end < $start
                || ($policy->effective_to !== null && $end > $policy->effective_to->toDateString())) {
                throw ValidationException::withMessages(['starts_on' => __('Choose a prospective window within the reviewed version’s effective dates.')]);
            }
            $fiscal = $this->calendar->window($org->id, $entityId, $start, $entity->fiscalYearStartMonth);
            if ($fiscal === null || $end > $fiscal->end) {
                throw ValidationException::withMessages(['ends_on' => __('The activation must end within one fiscal year.')]);
            }
            $activations = $this->activations($org, $entityId);
            if ((clone $activations)->where('version_id', $versionId)->exists()) {
                throw ValidationException::withMessages(['review' => __('This version has already been activated. Add and review a new version.')]);
            }
            $id = $activations->insertGetId([
                'organization_id' => $org->id, 'legal_entity_id' => $entityId, 'version_id' => $versionId,
                'approval_id' => $authority['approvalId'], 'fingerprint' => $authority['fingerprint'],
                'starts_on' => $start, 'ends_on' => $end, 'activated_by' => $actor->id, 'activated_at' => now(),
                'fiscal_year_starts_on' => $fiscal->start, 'fiscal_year_ends_on' => $fiscal->end,
            ]);
            $this->audit->record($org, $actor, 'finance.reviewed_tax_activation.created', 'reviewed_invoice_tax_activation', $id, [
                'entity_id' => $entityId, 'version_id' => $versionId, 'approval_id' => $authority['approvalId'],
            ]);

            return $this->activationState($org, $entityId, $activations->where('id', $id)->firstOrFail());
        });
    }

    /** @return array<string,mixed> */
    public function revoke(Organization $org, Membership $actor, int $entityId, int $versionId): array
    {
        return DB::transaction(function () use ($org, $actor, $entityId, $versionId): array {
            $this->entity($org, $entityId, true);
            $actor = $this->manager($org, $actor, 'access.manage', true);
            $activation = $this->activations($org, $entityId)->where('version_id', $versionId)->firstOrFail();
            $query = $this->revocations($org, $entityId, (int) $activation->id);
            if (! $query->exists()) {
                $id = $query->insertGetId([
                    'organization_id' => $org->id, 'legal_entity_id' => $entityId, 'activation_id' => (int) $activation->id,
                    'revoked_by' => $actor->id, 'revoked_at' => now(),
                ]);
                $this->audit->record($org, $actor, 'finance.reviewed_tax_activation.revoked', 'reviewed_invoice_tax_revocation', $id, [
                    'entity_id' => $entityId, 'version_id' => $versionId, 'activation_id' => (int) $activation->id,
                ]);
            }

            return $this->activationState($org, $entityId, $activation);
        });
    }

    /** @return array<string,mixed> */
    public function history(Organization $org, Membership $actor, int $entityId, int $invoiceId, ?int $before, ?string $fiscalYearStart): array
    {
        $this->manager($org, $actor, 'finance.manage');
        $this->entity($org, $entityId);
        $this->invoice($org, $entityId, $invoiceId);
        $rows = $this->estimates($org, $entityId, $invoiceId)
            ->when($fiscalYearStart !== null, fn (Builder $query) => $query->where('fiscal_year_starts_on', $fiscalYearStart))
            ->when($before !== null, fn (Builder $query) => $query->where('id', '<', $before))
            ->orderByDesc('id')->limit(51)->get();

        return [
            'internalDraftOnly' => true, 'reason' => $this->blockedReason(),
            'estimates' => $rows->take(50)->map(self::estimateState(...))->values()->all(),
            'nextBefore' => $rows->count() > 50 ? (int) $rows[49]->id : null,
        ];
    }

    public function invoiceCalendar(Organization $org, Membership $actor, int $entityId, int $invoiceId, string $date): ?AccountingYearWindow
    {
        $this->manager($org, $actor, 'finance.manage');
        $entity = $this->entity($org, $entityId);
        $this->invoice($org, $entityId, $invoiceId);

        return $this->calendar->window($org->id, $entityId, $date, $entity->fiscalYearStartMonth);
    }

    /** @return array<string,mixed> */
    public function estimate(Organization $org, Membership $actor, int $entityId, int $invoiceId, string $treatment, string $date): array
    {
        return DB::transaction(function () use ($org, $actor, $entityId, $invoiceId, $treatment, $date): array {
            $entity = $this->entity($org, $entityId, true);
            $actor = $this->manager($org, $actor, 'finance.manage', true);
            $invoice = $this->invoice($org, $entityId, $invoiceId, true);
            // Role assignments may have changed while this operation waited for the invoice.
            $this->manager($org, $actor, 'finance.manage');
            self::requireActiveEntity($entity);
            $this->requireEnabled();
            if ($invoice->status !== 'draft' || $invoice->currency !== $entity->currency) {
                throw ValidationException::withMessages(['invoice' => __('Select a saved draft in the legal entity’s currency.')]);
            }
            $today = now()->toDateString();
            $policy = InvoiceTaxPolicyVersion::query()->ofEntity($org->id, $entityId)->where('treatment', $treatment)
                ->where('effective_from', '<=', max($today, $date))->orderByDesc('effective_from')->orderByDesc('id')->first();
            if ($policy === null || min($today, $date) < $policy->effective_from->toDateString()) {
                self::unavailablePolicy();
            }
            $authority = $this->authority($org, $entity, $policy);
            $activation = $this->activations($org, $entityId)->where('version_id', $policy->id)->first();
            if ($authority === null || $activation === null || (int) $activation->approval_id !== $authority['approvalId']
                || ! hash_equals((string) $activation->fingerprint, $authority['fingerprint'])
                || min($today, $date) < (string) $activation->starts_on
                || max($today, $date) > (string) $activation->ends_on
                || ($policy->effective_to !== null && max($today, $date) > $policy->effective_to->toDateString())
                || $this->revocations($org, $entityId, (int) $activation->id)->exists()) {
                self::unavailablePolicy();
            }

            if ($this->years->baseline($org->id, $entityId) !== null) {
                $window = $this->years->resolve($org->id, $entityId, min($today, $date));
                if ($window === null || $window->start !== (string) $activation->fiscal_year_starts_on
                    || $window->end !== (string) $activation->fiscal_year_ends_on || max($today, $date) > $window->end) {
                    self::unavailablePolicy();
                }
            }

            $lines = InvoiceLine::query()->where('organization_id', $org->id)->where('invoice_id', $invoiceId)
                ->orderBy('id')->get(['id', 'quantity', 'unit_price']);
            $lineBasis = [];
            $subtotal = '0';
            foreach ($lines as $line) {
                if (! is_numeric($line->quantity) || ! is_numeric($line->unit_price)
                    || bccomp($line->quantity, '0', 6) <= 0 || bccomp($line->unit_price, '0', 4) < 0) {
                    self::unavailableAmount();
                }
                $lineBasis[] = [$line->id, $line->quantity, $line->unit_price];
                $subtotal = bcadd($subtotal, bcmul($line->quantity, $line->unit_price, 10), 10);
            }
            $rate = $policy->rate;
            if (! is_numeric($rate) || $lineBasis === [] || bccomp($subtotal, '0', 10) <= 0) {
                self::unavailableAmount();
            }
            $basis = $authority['assessment'];
            $net = self::rounded($subtotal, $basis['rounding_mode'], $basis['rounding_scale']);
            $tax = self::rounded(bcdiv(bcmul($subtotal, $rate, 14), '100', 16), $basis['rounding_mode'], $basis['rounding_scale']);
            $gross = bcadd($net, $tax, 4);
            if (bccomp($gross, '9999999999999999.9999', 4) > 0) {
                self::unavailableAmount();
            }
            $estimates = $this->estimates($org, $entityId, $invoiceId);
            $id = $estimates->insertGetId([
                'organization_id' => $org->id, 'legal_entity_id' => $entityId, 'invoice_id' => $invoiceId,
                'activation_id' => (int) $activation->id, 'recorded_by' => $actor->id,
                'assessment_date' => $date, 'currency' => $invoice->currency, 'treatment' => $treatment,
                'fiscal_year_starts_on' => (string) $activation->fiscal_year_starts_on, 'fiscal_year_ends_on' => (string) $activation->fiscal_year_ends_on,
                'rate' => $rate, 'net' => $net, 'estimated_tax' => $tax, 'gross' => $gross,
                'line_fingerprint' => hash('sha256', json_encode($lineBasis, JSON_THROW_ON_ERROR)),
                'calculation_basis' => json_encode([
                    ...$basis, 'algorithm' => 'exclusive_net_v1', 'source_reference' => $policy->source_reference,
                    'review_fingerprint' => $authority['fingerprint'], 'approval_id' => $authority['approvalId'], 'version_id' => $policy->id,
                ], JSON_THROW_ON_ERROR), 'recorded_at' => now(),
            ]);
            $this->audit->record($org, $actor, 'finance.reviewed_tax_estimate.recorded', 'reviewed_invoice_tax_estimate', $id, [
                'entity_id' => $entityId, 'invoice_id' => $invoiceId, 'activation_id' => (int) $activation->id,
            ]);

            return self::estimateState($estimates->where('id', $id)->firstOrFail());
        });
    }

    /**
     * @param  numeric-string  $amount
     * @return numeric-string
     */
    private static function rounded(string $amount, string $mode, ?int $scale): string
    {
        if ($mode === 'none') {
            if (bccomp($amount, bcadd($amount, '0', 4), 16) !== 0) {
                self::unavailableAmount();
            }

            return bcadd($amount, '0', 4);
        }
        abort_unless($scale !== null && $scale >= 0 && $scale <= 4, 500);
        $truncated = bcadd($amount, '0', $scale);
        if ($mode === 'toward_zero') {
            return bcadd($truncated, '0', 4);
        }
        $unit = bcdiv('1', bcpow('10', (string) $scale, 0), $scale);
        $half = bcdiv($unit, '2', $scale + 1);
        $side = bccomp(bcsub($amount, $truncated, 16), $half, 16);
        $odd = (int) substr($truncated, -1) % 2 !== 0;

        return bcadd($truncated, $side > 0 || ($side === 0 && ($mode === 'half_up' || $odd)) ? $unit : '0', 4);
    }

    /**
     * @return array{approvalId:int,fingerprint:string,authorUserId:int,requesterUserId:int,assessment:array{assessment_date:string,source_revision:string,basis:string,rounding_mode:string,rounding_scale:int|null}}|null
     */
    private function authority(Organization $org, LegalEntitySummary $entity, InvoiceTaxPolicyVersion $policy): ?array
    {
        $authority = $this->reviews->approvedAuthority($org, FinancialConfigurationKind::Tax, $entity, $policy->id, new FinancialConfigurationVersion(
            $policy->recorded_by, $policy->provenance, $policy->source_reference, $policy->effective_from->toDateString(),
            $policy->effective_to?->toDateString(), ['treatment' => $policy->treatment, 'rate' => $policy->rate],
        ));
        $basis = $authority['assessment'] ?? null;
        if ($basis === null || $basis['basis'] !== 'exclusive_net' || ! in_array($basis['rounding_mode'], ['none', 'toward_zero', 'half_up', 'half_even'], true)
            || ($basis['rounding_mode'] === 'none' ? $basis['rounding_scale'] !== null : ($basis['rounding_scale'] === null || $basis['rounding_scale'] < 0 || $basis['rounding_scale'] > 4))) {
            return null;
        }

        return $authority;
    }

    private static function requireActiveEntity(LegalEntitySummary $entity): void
    {
        if ($entity->status !== 'active') {
            throw ValidationException::withMessages(['entity' => __('Choose an active legal entity.')]);
        }
    }

    private function requireEnabled(): void
    {
        $reason = $this->blockedReason();
        if ($reason !== null) {
            throw new HttpException(409, $reason);
        }
    }

    private static function unavailablePolicy(): never
    {
        throw ValidationException::withMessages(['policy' => __('No current reviewed version is active for both dates.')]);
    }

    private static function unavailableAmount(): never
    {
        throw ValidationException::withMessages(['invoice' => __('The draft amount cannot be stored exactly under the reviewed calculation method.')]);
    }

    private function entity(Organization $org, int $id, bool $lock = false): LegalEntitySummary
    {
        $entity = $lock ? $this->entities->lock($org->id, $id) : $this->entities->find($org->id, $id);
        abort_if($entity === null, 404);

        return $entity;
    }

    private function policy(Organization $org, int $entity, int $id): InvoiceTaxPolicyVersion
    {
        return InvoiceTaxPolicyVersion::query()->ofEntity($org->id, $entity)->whereKey($id)->firstOrFail();
    }

    private function invoice(Organization $org, int $entity, int $id, bool $lock = false): Invoice
    {
        return Invoice::query()->ofEntity($org->id, $entity)->whereKey($id)->when($lock, fn ($query) => $query->lockForUpdate())->firstOrFail();
    }

    private function activations(Organization $org, int $entity): Builder
    {
        return DB::table('reviewed_invoice_tax_activations')->where('organization_id', $org->id)->where('legal_entity_id', $entity);
    }

    private function revocations(Organization $org, int $entity, int $activation): Builder
    {
        return DB::table('reviewed_invoice_tax_revocations')->where('organization_id', $org->id)
            ->where('legal_entity_id', $entity)->where('activation_id', $activation);
    }

    private function estimates(Organization $org, int $entity, int $invoice): Builder
    {
        return DB::table('reviewed_invoice_tax_estimates')->where('organization_id', $org->id)
            ->where('legal_entity_id', $entity)->where('invoice_id', $invoice);
    }

    /** @return array<string,mixed> */
    private function activationState(Organization $org, int $entity, stdClass $row): array
    {
        $revocation = $this->revocations($org, $entity, (int) $row->id)->first();

        return ['id' => (int) $row->id, 'versionId' => (int) $row->version_id, 'startsOn' => (string) $row->starts_on,
            'endsOn' => (string) $row->ends_on, 'fiscalYearStartsOn' => (string) $row->fiscal_year_starts_on,
            'fiscalYearEndsOn' => (string) $row->fiscal_year_ends_on, 'activatedAt' => (string) $row->activated_at,
            'revokedAt' => $revocation === null ? null : (string) $revocation->revoked_at];
    }

    /** @return array<string,mixed> */
    private static function estimateState(stdClass $row): array
    {
        return [
            'id' => (int) $row->id, 'activationId' => (int) $row->activation_id,
            'assessmentDate' => (string) $row->assessment_date,
            'fiscalYearStartsOn' => (string) $row->fiscal_year_starts_on, 'fiscalYearEndsOn' => (string) $row->fiscal_year_ends_on,
            'currency' => (string) $row->currency,
            'treatment' => (string) $row->treatment, 'rate' => (string) $row->rate,
            'net' => (string) $row->net, 'estimatedTax' => (string) $row->estimated_tax, 'gross' => (string) $row->gross,
            'calculationBasis' => json_decode((string) $row->calculation_basis, true, flags: JSON_THROW_ON_ERROR),
            'recordedAt' => (string) $row->recorded_at,
        ];
    }
}
