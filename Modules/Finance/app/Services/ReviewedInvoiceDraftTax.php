<?php

namespace Modules\Finance\Services;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Contracts\Access\LegalEntities;
use App\Contracts\Access\LegalEntitySummary;
use App\Contracts\Finance\EntityMonetaryEvidence;
use App\Contracts\Sales\AcceptedOrderSnapshot;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Models\Invoice;
use Modules\Finance\Models\InvoiceLine;
use stdClass;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class ReviewedInvoiceDraftTax
{
    public function __construct(
        private readonly LegalEntities $entities,
        private readonly AuditTrail $audit,
        private readonly EntityMonetaryEvidence $monetaryEvidence,
        private readonly ReviewedDraftInvoiceTaxEstimates $estimates,
        private readonly ReviewedInvoiceApplicationPolicy $policies,
        private readonly AccessControl $access,
    ) {}

    /** @return array<string,mixed> */
    public function state(Organization $org, Membership $actor, int $entityId, int $invoiceId): array
    {
        $this->estimates->manager($org, $actor, 'finance.manage');
        $entity = $this->entity($org, $entityId);
        $invoice = $this->invoice($org, $entityId, $invoiceId);
        $latest = $this->applications($invoice)->latest('id')->first();
        $line = $this->singleLine($invoice);
        $fingerprint = $line === null ? null : self::fingerprint($invoice, $line);
        $today = now()->toDateString();
        $reason = $this->blockedReason();
        if ($latest === null) {
            $state = $line === null ? 'unsupported' : 'none';
        } else {
            $policy = $reason === null && $entity->status === 'active' && $invoice->status === 'draft'
                && $invoice->currency === $entity->currency && $invoice->due_on->toDateString() >= $today
                && ! $this->monetaryEvidence->hasCurrencyMismatch($org->id, $entityId, $entity->currency)
                && (string) $latest->issue_date === $today && $fingerprint !== null
                && hash_equals((string) $latest->draft_fingerprint, $fingerprint)
                ? $this->policies->current($org, $entity, $today, (string) $latest->treatment, (int) $latest->activation_id) : null;
            $state = $policy === null ? 'stale' : 'applied';
        }

        return [
            'state' => $invoice->status === 'draft' ? $state : 'not_draft', 'reason' => $reason, 'issueDate' => $today,
            'draftRevision' => $invoice->status === 'draft' && $fingerprint !== null ? self::revision($fingerprint, $latest) : null,
            'application' => $latest === null ? null : self::applicationState($latest),
        ];
    }

    /** @return array<string,mixed> */
    public function apply(Organization $org, Membership $actor, int $entityId, int $invoiceId, int $activationId, string $treatment, string $date, string $expectedRevision): array
    {
        return $this->applyReviewed($org, $actor, $entityId, $invoiceId, $activationId, $treatment, $date, $expectedRevision, null, null);
    }

    /** Dedicated exact order-only application. Caller retains the encompassing issue/bind transaction.
     * @return array<string,mixed>
     */
    public function applyOrder(Organization $org, Membership $actor, AcceptedOrderSnapshot $order, int $invoiceId, int $activationId, string $treatment, string $date, string $expectedRevision): array
    {
        if (DB::transactionLevel() === 0 || config('finance-estimates.reviewed_order_invoice_issuance') !== true) {
            throw ValidationException::withMessages(['invoice' => __('Reviewed order invoice issuance is not available.')]);
        }

        return $this->applyReviewed($org, $actor, $order->sellerId, $invoiceId, $activationId, $treatment, $date, $expectedRevision, $order, null);
    }

    /**
     * A new system-origin draft may be applied only under the exact independently reviewed execution.
     *
     * @return array<string,mixed>
     */
    public function applyAutomaticOrder(Organization $org, AutomaticCheckoutExecutionPermit $execution, AcceptedOrderSnapshot $order, int $invoiceId, string $treatment): array
    {
        $execution->assertFor($org, $order->orderId);
        $invoice = $this->invoice($org, $order->sellerId, $invoiceId, true);
        $line = $this->singleLine($invoice);
        if ($line === null || $this->applications($invoice)->exists() || $execution->issueOn !== now()->toDateString()
            || $invoice->due_on->toDateString() !== $execution->dueOn) {
            throw ValidationException::withMessages(['invoice' => __('The accepted order does not match the reviewed invoice tax policy.')]);
        }

        return $this->applyReviewed($org, null, $order->sellerId, $invoiceId, $execution->activationId, $treatment, $execution->issueOn, self::revision(self::fingerprint($invoice, $line), null), $order, $execution);
    }

    /** @return array<string,mixed> */
    private function applyReviewed(Organization $org, ?Membership $actor, int $entityId, int $invoiceId, int $activationId, string $treatment, string $date, string $expectedRevision, ?AcceptedOrderSnapshot $order, ?AutomaticCheckoutExecutionPermit $execution): array
    {
        return DB::transaction(function () use ($org, $actor, $entityId, $invoiceId, $activationId, $treatment, $date, $expectedRevision, $order, $execution): array {
            $entity = $this->entity($org, $entityId, true);
            if ($actor !== null) {
                $actor = $order === null
                    ? $this->estimates->manager($org, $actor, 'finance.manage', true)
                    : $this->access->lockGlobalPermission($org, $actor, 'finance.manage');
                $this->estimates->manager($org, $actor, 'finance.manage');
            } elseif ($execution === null || $order === null) {
                throw ValidationException::withMessages(['invoice' => __('Reviewed order invoice issuance is not available.')]);
            }
            $invoice = $this->invoice($org, $entityId, $invoiceId, true);
            $reason = $order === null ? $this->blockedReason() : $this->estimates->blockedReason();
            if ($reason !== null) {
                throw new HttpException(409, $reason);
            }
            if ($entity->status !== 'active') {
                throw ValidationException::withMessages(['entity' => __('Choose an active legal entity.')]);
            }
            if ($invoice->status !== 'draft' || $invoice->entry_id !== null || $invoice->currency !== $entity->currency
                || $invoice->allocations()->exists()) {
                throw ValidationException::withMessages(['invoice' => __('Select a saved draft in the legal entity’s currency.')]);
            }
            if ($this->monetaryEvidence->hasCurrencyMismatch($org->id, $entityId, $entity->currency)) {
                throw ValidationException::withMessages(['currency' => __('Existing financial records use another currency. Review this entity’s books before recording new amounts.')]);
            }
            if ($date !== now()->toDateString() || $date > $invoice->due_on->toDateString()) {
                throw ValidationException::withMessages(['issue_date' => __('Use today’s issue date and a due date on or after it.')]);
            }

            $line = $this->singleLine($invoice);
            if ($line === null || ! is_numeric($line->quantity) || ! is_numeric($line->unit_price) || ! is_numeric($line->tax_rate)
                || bccomp($line->quantity, '0', 6) <= 0 || bccomp($line->unit_price, '0', 4) <= 0) {
                throw ValidationException::withMessages(['invoice' => __('Reviewed tax is available for a saved single-line draft with a positive amount.')]);
            }
            if (bccomp($line->tax_rate, '0', 4) !== 0) {
                throw ValidationException::withMessages(['invoice' => __('Reviewed tax cannot replace an existing line rate in this draft.')]);
            }
            $applications = $this->applications($invoice);
            $latest = (clone $applications)->latest('id')->first();
            $fingerprint = self::fingerprint($invoice, $line);
            if (! hash_equals(self::revision($fingerprint, $latest), $expectedRevision)) {
                throw ValidationException::withMessages(['draft_revision' => __('This draft changed. Review the latest amounts before applying tax.')]);
            }

            $policy = $this->policies->current($org, $entity, $date, $treatment, $activationId);
            if ($policy === null) {
                throw ValidationException::withMessages(['policy' => __('No current reviewed version is active for this issue date.')]);
            }
            $basis = bcmul($line->quantity, $line->unit_price, 10);
            $net = self::rounded($basis, $policy['mode'], $policy['scale']);
            $tax = self::rounded(bcdiv(bcmul($basis, $policy['rate'], 14), '100', 16), $policy['mode'], $policy['scale']);
            $gross = bcadd($net, $tax, 4);
            if (bccomp($net, '0', 4) <= 0 || bccomp($gross, '9999999999999999.9999', 4) > 0) {
                self::invalidAmount();
            }
            if ($order !== null && ($order->organizationId !== $org->id || $order->sellerId !== $entityId
                || $order->accountId !== $invoice->account_id || $order->currency !== $invoice->currency || $invoice->project_id !== null
                || $order->offerId !== $line->offer_id || ! in_array($line->description, [$order->titleEn, $order->titleFr], true)
                || $line->quantity !== '1.000000' || $line->unit_price !== $order->net || $order->buyerAcceptedOn > $date
                || $policy['sourceReference'] !== $order->taxPolicy || $policy['rate'] !== $order->taxRate
                || $policy['mode'] !== 'half_up' || $policy['scale'] !== $order->minorUnits
                || $net !== $order->net || $tax !== $order->tax || $gross !== $order->total)) {
                throw ValidationException::withMessages(['invoice' => __('The accepted order does not match the reviewed invoice tax policy.')]);
            }
            $id = $applications->insertGetId([
                'organization_id' => $org->id, 'legal_entity_id' => $entityId, 'invoice_id' => $invoiceId,
                'line_id' => $line->id, 'activation_id' => $activationId, 'applied_by' => $actor?->id, 'automatic_execution_id' => $execution?->id,
                'draft_fingerprint' => $fingerprint, 'currency' => $invoice->currency, 'issue_date' => $date,
                'fiscal_year_starts_on' => $policy['fiscalStart'], 'fiscal_year_ends_on' => $policy['fiscalEnd'],
                'treatment' => $treatment, 'rate' => $policy['rate'], 'quantity' => $line->quantity, 'unit_price' => $line->unit_price,
                'net' => $net, 'tax' => $tax, 'gross' => $gross, 'applied_at' => now(),
                'policy_evidence' => json_encode([
                    'algorithm' => 'exclusive_net_line_v1', 'version_id' => $policy['versionId'], 'approval_id' => $policy['approvalId'],
                    'review_fingerprint' => $policy['reviewFingerprint'], 'source_reference' => $policy['sourceReference'],
                    'source_revision' => $policy['sourceRevision'], 'rounding_mode' => $policy['mode'], 'rounding_scale' => $policy['scale'],
                ], JSON_THROW_ON_ERROR),
            ]);
            $this->audit->record($org, $actor, 'finance.invoice_draft_tax.applied', 'draft_invoice_tax_application', $id, [
                'entity_id' => $entityId, 'invoice_id' => $invoiceId, 'activation_id' => $activationId, 'line_id' => $line->id,
            ]);
            $current = $applications->where('id', $id)->firstOrFail();

            return ['state' => 'applied', 'reason' => null, 'issueDate' => $date, 'draftRevision' => self::revision($fingerprint, $current),
                'application' => self::applicationState($current)];
        });
    }

    private function blockedReason(): ?string
    {
        return config('finance-estimates.reviewed_draft_tax_application') === true ? $this->estimates->blockedReason() : 'not_released';
    }

    private function entity(Organization $org, int $id, bool $lock = false): LegalEntitySummary
    {
        $entity = $lock ? $this->entities->lock($org->id, $id) : $this->entities->find($org->id, $id);
        abort_if($entity === null, 404);

        return $entity;
    }

    private function invoice(Organization $org, int $entity, int $id, bool $lock = false): Invoice
    {
        return Invoice::query()->ofEntity($org->id, $entity)->whereKey($id)->when($lock, fn ($query) => $query->lockForUpdate())->firstOrFail();
    }

    private function singleLine(Invoice $invoice): ?InvoiceLine
    {
        $lines = InvoiceLine::query()->where('organization_id', $invoice->organization_id)->where('invoice_id', $invoice->id)->limit(2)->get();

        return $lines->count() === 1 ? $lines->first() : null;
    }

    private function applications(Invoice $invoice): Builder
    {
        return DB::table('draft_invoice_tax_applications')->where('organization_id', $invoice->organization_id)
            ->where('legal_entity_id', $invoice->legal_entity_id)->where('invoice_id', $invoice->id);
    }

    public static function fingerprint(Invoice $invoice, InvoiceLine $line): string
    {
        return hash('sha256', json_encode([
            $invoice->id, $invoice->account_id, $invoice->project_id, $invoice->currency, $invoice->due_on->toDateString(),
            $line->id, $line->description, $line->offer_id, $line->quantity, $line->unit_price, $line->tax_rate,
        ], JSON_THROW_ON_ERROR));
    }

    private static function revision(string $fingerprint, ?stdClass $latest): string
    {
        return hash('sha256', $fingerprint.':'.($latest === null ? 'none' : (string) $latest->id));
    }

    /** @return array<string,mixed> */
    private static function applicationState(stdClass $row): array
    {
        return [
            'id' => (int) $row->id, 'activationId' => (int) $row->activation_id, 'lineId' => (int) $row->line_id,
            'issueDate' => (string) $row->issue_date, 'fiscalYearStartsOn' => (string) $row->fiscal_year_starts_on,
            'fiscalYearEndsOn' => (string) $row->fiscal_year_ends_on, 'currency' => (string) $row->currency,
            'treatment' => (string) $row->treatment, 'rate' => (string) $row->rate, 'net' => (string) $row->net,
            'tax' => (string) $row->tax, 'gross' => (string) $row->gross,
        ];
    }

    /**
     * @param  numeric-string  $amount
     * @return numeric-string
     */
    private static function rounded(string $amount, string $mode, ?int $scale): string
    {
        if ($mode === 'none') {
            $exact = bcadd($amount, '0', 4);
            if (bccomp($amount, $exact, 16) !== 0) {
                self::invalidAmount();
            }

            return $exact;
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

    private static function invalidAmount(): never
    {
        throw ValidationException::withMessages(['invoice' => __('The draft amount cannot be stored exactly under the reviewed calculation method.')]);
    }
}
