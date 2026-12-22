<?php

namespace Modules\Finance\Services;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Contracts\Access\LegalEntities;
use App\Contracts\Access\LegalEntitySummary;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Models\Invoice;
use Modules\Finance\Models\InvoiceLine;
use Modules\Finance\Models\InvoiceTaxEstimate;
use Modules\Finance\Models\InvoiceTaxPolicyVersion;

/** Draft-only observations. Nothing from this service changes an invoice or its actual amounts. */
final class DraftInvoiceTaxEstimates
{
    public const array TREATMENTS = ['taxable', 'zero_rated', 'exempt', 'out_of_scope'];

    private const string MAX_MONEY = '9999999999999999.9999';

    public function __construct(
        private readonly LegalEntities $entities,
        private readonly AuditTrail $audit,
        private readonly AccessControl $access,
    ) {}

    public function devEstimatesAllowed(): bool
    {
        $allowed = ['local', 'development', 'testing'];

        return app()->environment($allowed) && in_array(config('app.env'), $allowed, true);
    }

    /** @return array<string, mixed> */
    public function policies(Organization $organization, LegalEntitySummary $entity, string $assessmentDate): array
    {
        $dev = $this->devEstimatesAllowed();
        $versions = InvoiceTaxPolicyVersion::query()->ofEntity($organization->id, $entity->id)
            ->when(! $dev, fn ($query) => $query->where('provenance', '!=', 'synthetic'))
            ->orderByDesc('effective_from')->orderByDesc('id')->limit(100)->get();
        $settings = [];
        foreach (self::TREATMENTS as $treatment) {
            $policy = $this->currentPolicy($organization->id, $entity->id, $treatment, $assessmentDate);
            $settings[$treatment] = $policy === null ? ['state' => 'unconfigured', 'policy' => null]
                : ['state' => 'configured_unverified', 'policy' => self::policyRow($policy)];
        }

        return [
            'entityId' => $entity->id,
            'currency' => $entity->currency,
            'assessmentDate' => $assessmentDate,
            'canEstimate' => $dev,
            'canUseSynthetic' => $dev,
            'settings' => $settings,
            'versions' => $versions->map(self::policyRow(...))->all(),
        ];
    }

    /** @param array{treatment:string, rate:?string, provenance:string, source_reference:string, effective_from:string, effective_to:?string} $data */
    public function recordPolicy(Organization $organization, Membership $actor, int $entityId, array $data): InvoiceTaxPolicyVersion
    {
        if ($data['provenance'] === 'synthetic' && ! $this->devEstimatesAllowed()) {
            throw ValidationException::withMessages(['provenance' => __('Synthetic settings are only available in development.')]);
        }

        $rate = Money::of($data['rate']);
        if ($data['treatment'] === 'taxable') {
            if (! Money::isPositive($rate) || Money::cmp($rate, '100') > 0) {
                throw ValidationException::withMessages(['rate' => __('Enter a rate above zero and no higher than 100 for a taxable estimate.')]);
            }
        } elseif (! Money::isZero($rate)) {
            throw ValidationException::withMessages(['rate' => __('Only a taxable estimate can have a nonzero rate.')]);
        }

        return DB::transaction(function () use ($organization, $actor, $entityId, $data, $rate): InvoiceTaxPolicyVersion {
            $entity = $this->entities->lock($organization->id, $entityId);
            abort_if($entity === null, 404);
            $current = $this->currentManager($organization, $actor);
            $policy = InvoiceTaxPolicyVersion::query()->create([
                ...$data,
                'organization_id' => $organization->id,
                'legal_entity_id' => $entity->id,
                'recorded_by' => $current->id,
                'rate' => $rate,
                'recorded_at' => now(),
            ]);
            $this->audit->record($organization, $current, 'finance.invoice_tax_policy.recorded', 'invoice_tax_policy_version', $policy->id, [
                'entity_id' => $entity->id, 'treatment' => $policy->treatment, 'provenance' => $policy->provenance,
            ]);

            return $policy;
        });
    }

    /** @return array<string, mixed> */
    public function preview(Organization $organization, LegalEntitySummary $entity, int $invoiceId): array
    {
        $invoice = $this->invoice($organization->id, $entity->id, $invoiceId);
        if ($invoice->status !== 'draft' || ! $this->devEstimatesAllowed()) {
            return [
                'invoiceId' => $invoiceId,
                'state' => $invoice->status !== 'draft' ? 'not_draft' : 'disabled',
                'estimate' => null,
            ];
        }
        $last = InvoiceTaxEstimate::query()->ofEntity($organization->id, $entity->id)->where('invoice_id', $invoiceId)->latest('id')->first();
        if ($last === null) {
            return ['invoiceId' => $invoiceId, 'state' => 'missing', 'estimate' => null];
        }

        $current = $this->currentPolicy($organization->id, $entity->id, $last->treatment, $last->assessment_date->toDateString());
        $lines = $this->lines($invoice);
        $stale = self::fingerprint($lines) !== $last->line_fingerprint
            || $last->currency !== $invoice->currency || $invoice->currency !== $entity->currency
            || $current?->id !== $last->policy_version_id;

        return ['invoiceId' => $invoiceId, 'state' => $stale ? 'stale' : 'recorded', 'estimate' => self::estimateRow($last)];
    }

    public function recordEstimate(Organization $organization, Membership $actor, int $entityId, int $invoiceId, string $treatment, string $assessmentDate): InvoiceTaxEstimate
    {
        return DB::transaction(function () use ($organization, $actor, $entityId, $invoiceId, $treatment, $assessmentDate): InvoiceTaxEstimate {
            // Match the existing invoice draft and issue order: entity before invoice.
            $entity = $this->entities->lock($organization->id, $entityId);
            abort_if($entity === null, 404);
            $current = $this->currentManager($organization, $actor);
            $invoice = $this->invoice($organization->id, $entity->id, $invoiceId, true);
            if ($invoice->status !== 'draft') {
                throw ValidationException::withMessages(['invoice' => __('Create estimates only for saved invoice drafts.')]);
            }
            if (! $this->devEstimatesAllowed()) {
                throw ValidationException::withMessages(['policy' => __('Tax estimates are disabled until production policy verification is available.')]);
            }
            if ($invoice->currency !== $entity->currency) {
                throw ValidationException::withMessages(['currency' => __('This invoice draft uses a different currency from its legal entity.')]);
            }
            $policy = $this->currentPolicy($organization->id, $entity->id, $treatment, $assessmentDate);
            if ($policy === null) {
                throw ValidationException::withMessages(['policy' => __('No estimate policy is configured for this treatment and assessment date.')]);
            }
            $rate = $policy->rate;
            if (! is_numeric($rate)) {
                throw ValidationException::withMessages(['policy' => __('No estimate policy is configured for this treatment and assessment date.')]);
            }
            $lines = $this->lines($invoice);
            $subtotal = '0';
            foreach ($lines as $line) {
                $subtotal = bcadd($subtotal, bcmul($line['quantity'], $line['price'], 10), 10);
            }
            // One deliberate fixed-four display estimate, not a statutory rounding rule.
            $net = bcadd($subtotal, '0.00005', 4);
            $tax = bcadd(bcdiv(bcmul($subtotal, $rate, 14), '100', 16), '0.00005', 4);
            $gross = bcadd($net, $tax, 4);
            if ($lines === [] || ! Money::isPositive($net) || Money::cmp($gross, self::MAX_MONEY) > 0) {
                throw ValidationException::withMessages(['invoice' => __('The draft amount is outside the available estimate range.')]);
            }

            $estimate = InvoiceTaxEstimate::query()->create([
                'organization_id' => $organization->id,
                'legal_entity_id' => $entity->id,
                'invoice_id' => $invoice->id,
                'policy_version_id' => $policy->id,
                'recorded_by' => $current->id,
                'assessment_date' => $assessmentDate,
                'currency' => $invoice->currency,
                'treatment' => $policy->treatment,
                'rate' => $policy->rate,
                'provenance' => $policy->provenance,
                'net' => $net,
                'estimated_tax' => $tax,
                'gross' => $gross,
                'line_fingerprint' => self::fingerprint($lines),
                'recorded_at' => now(),
            ]);
            $this->audit->record($organization, $current, 'finance.invoice_tax_estimate.recorded', 'invoice_tax_estimate', $estimate->id, [
                'entity_id' => $entity->id, 'invoice_id' => $invoice->id, 'policy_version_id' => $policy->id,
            ]);

            return $estimate;
        });
    }

    private function currentManager(Organization $organization, Membership $actor): Membership
    {
        $current = Membership::query()->where('organization_id', $organization->id)->whereKey($actor->id)
            ->where('user_id', $actor->user_id)->where('status', 'active')->lockForUpdate()->first();
        $user = $current === null ? null : User::query()->find($current->user_id);
        abort_unless($current !== null && $user !== null && $this->access->hasPermission($user, $organization, 'finance.manage'), 403);

        return $current;
    }

    private function invoice(int $organizationId, int $entityId, int $id, bool $lock = false): Invoice
    {
        return Invoice::query()->ofEntity($organizationId, $entityId)->whereKey($id)->when($lock, fn ($query) => $query->lockForUpdate())->firstOrFail();
    }

    private function currentPolicy(int $organizationId, int $entityId, string $treatment, string $assessmentDate): ?InvoiceTaxPolicyVersion
    {
        // Determine precedence first. If the latest version is expired, do not
        // silently revive an older version that once had an open-ended window.
        $policy = InvoiceTaxPolicyVersion::query()->ofEntity($organizationId, $entityId)->where('treatment', $treatment)
            ->whereDate('effective_from', '<=', $assessmentDate)
            ->orderByDesc('effective_from')->orderByDesc('id')->first();
        if ($policy === null || ($policy->effective_to !== null && $policy->effective_to->toDateString() < $assessmentDate)
            || ($policy->provenance === 'synthetic' && ! $this->devEstimatesAllowed())) {
            return null;
        }

        return $policy;
    }

    /** @return list<array{id:int, quantity:numeric-string, price:numeric-string}> */
    private function lines(Invoice $invoice): array
    {
        $lines = InvoiceLine::query()->where('organization_id', $invoice->organization_id)
            ->where('invoice_id', $invoice->id)->orderBy('id')->get(['id', 'quantity', 'unit_price']);
        $result = [];
        foreach ($lines as $line) {
            $quantity = $line->quantity;
            $price = $line->unit_price;
            if (! is_numeric($quantity) || ! is_numeric($price) || bccomp($quantity, '0', 6) <= 0 || bccomp($price, '0', 4) < 0) {
                throw ValidationException::withMessages(['invoice' => __('The draft amount is outside the available estimate range.')]);
            }
            $result[] = ['id' => $line->id, 'quantity' => $quantity, 'price' => $price];
        }

        return $result;
    }

    /** @param list<array{id:int, quantity:numeric-string, price:numeric-string}> $lines */
    private static function fingerprint(array $lines): string
    {
        return hash('sha256', json_encode($lines, JSON_THROW_ON_ERROR));
    }

    /** @return array<string, mixed> */
    public static function policyRow(InvoiceTaxPolicyVersion $policy): array
    {
        return [
            'id' => $policy->id, 'treatment' => $policy->treatment, 'rate' => $policy->rate,
            'provenance' => $policy->provenance, 'sourceReference' => $policy->source_reference,
            'effectiveFrom' => $policy->effective_from->toDateString(),
            'effectiveTo' => $policy->effective_to?->toDateString(),
            'recordedAt' => $policy->recorded_at->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public static function estimateRow(InvoiceTaxEstimate $estimate): array
    {
        return [
            'id' => $estimate->id, 'invoiceId' => $estimate->invoice_id, 'policyVersionId' => $estimate->policy_version_id,
            'assessmentDate' => $estimate->assessment_date->toDateString(), 'currency' => $estimate->currency,
            'treatment' => $estimate->treatment, 'rate' => $estimate->rate, 'provenance' => $estimate->provenance,
            'net' => $estimate->net, 'tax' => $estimate->estimated_tax, 'gross' => $estimate->gross,
            'recordedAt' => $estimate->recorded_at->toIso8601String(),
        ];
    }
}
