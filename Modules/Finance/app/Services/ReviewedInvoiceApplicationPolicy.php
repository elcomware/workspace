<?php

namespace Modules\Finance\Services;

use App\Contracts\Access\LegalEntitySummary;
use App\Models\Organization;
use App\Support\FinancialConfigurationKind;
use App\Support\FinancialConfigurationReviews;
use App\Support\FinancialConfigurationVersion;
use Illuminate\Support\Facades\DB;
use Modules\Finance\Models\InvoiceTaxPolicyVersion;

/** Strict date/window binding for actual billing drafts, even before any invoice is issued. */
final class ReviewedInvoiceApplicationPolicy
{
    public function __construct(
        private readonly FiscalCalendar $calendar,
        private readonly FinancialConfigurationReviews $reviews,
    ) {}

    /**
     * Resolve while the caller holds the selected legal entity row lock for writes.
     *
     * @return array{activationId:int,versionId:int,approvalId:int,reviewFingerprint:string,rate:numeric-string,mode:string,scale:int|null,sourceReference:string,sourceRevision:string,fiscalStart:string,fiscalEnd:string}|null
     */
    public function current(Organization $org, LegalEntitySummary $entity, string $date, string $treatment, int $expectedActivationId): ?array
    {
        $version = InvoiceTaxPolicyVersion::query()->ofEntity($org->id, $entity->id)->where('treatment', $treatment)
            ->where('effective_from', '<=', $date)->orderByDesc('effective_from')->orderByDesc('id')->first();
        if ($version === null || ! is_numeric($version->rate) || ($version->effective_to !== null && $version->effective_to->toDateString() < $date)) {
            return null;
        }
        $activation = DB::table('reviewed_invoice_tax_activations')->where('organization_id', $org->id)->where('legal_entity_id', $entity->id)
            ->where('version_id', $version->id)->where('id', $expectedActivationId)->first();
        if ($activation === null || (string) $activation->starts_on > $date || (string) $activation->ends_on < $date
            || DB::table('reviewed_invoice_tax_revocations')->where('organization_id', $org->id)->where('legal_entity_id', $entity->id)
                ->where('activation_id', $expectedActivationId)->exists()) {
            return null;
        }
        $year = $this->calendar->window($org->id, $entity->id, $date, $entity->fiscalYearStartMonth);
        if ($year === null || $year->start !== (string) $activation->fiscal_year_starts_on || $year->end !== (string) $activation->fiscal_year_ends_on) {
            return null;
        }
        $authority = $this->reviews->approvedAuthority($org, FinancialConfigurationKind::Tax, $entity, $version->id, new FinancialConfigurationVersion(
            $version->recorded_by, $version->provenance, $version->source_reference, $version->effective_from->toDateString(),
            $version->effective_to?->toDateString(), ['treatment' => $version->treatment, 'rate' => $version->rate],
        ));
        if ($authority === null || (int) $activation->approval_id !== $authority['approvalId']
            || ! hash_equals((string) $activation->fingerprint, $authority['fingerprint'])) {
            return null;
        }
        $basis = $authority['assessment'];
        $mode = $basis['rounding_mode'];
        $scale = $basis['rounding_scale'];
        if ($basis['basis'] !== 'exclusive_net'
            || ! in_array($mode, ['none', 'toward_zero', 'half_up', 'half_even'], true)
            || ($mode === 'none' ? $scale !== null : ($scale === null || $scale < 0 || $scale > 4))) {
            return null;
        }

        return [
            'activationId' => $expectedActivationId, 'versionId' => $version->id, 'approvalId' => $authority['approvalId'],
            'reviewFingerprint' => $authority['fingerprint'], 'rate' => $version->rate, 'mode' => $mode, 'scale' => $scale,
            'sourceReference' => $version->source_reference, 'sourceRevision' => $basis['source_revision'],
            'fiscalStart' => $year->start, 'fiscalEnd' => $year->end,
        ];
    }
}
