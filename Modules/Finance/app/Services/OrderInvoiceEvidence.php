<?php

namespace Modules\Finance\Services;

use App\Contracts\Access\Approvals;
use App\Contracts\Sales\AcceptedOrderSnapshot;
use Illuminate\Support\Facades\DB;
use Modules\Finance\Models\AutomaticCheckoutPolicy;
use Modules\Finance\Models\Invoice;
use Modules\Finance\Models\InvoiceLine;
use Modules\Finance\Models\OrderInvoiceBinding;

/** Freeze exact reviewed order/invoice evidence, never regenerate the order prices from generic rates. */
final class OrderInvoiceEvidence
{
    public function __construct(private readonly Approvals $approvals, private readonly AutomaticCheckoutExecutionEvidence $automatic) {}

    public function binding(AcceptedOrderSnapshot $order, Invoice $invoice): ?string
    {
        return $this->bindings($order, $invoice)[0] ?? null;
    }

    public function matches(AcceptedOrderSnapshot $order, Invoice $invoice, string $stored): bool
    {
        foreach ($this->bindings($order, $invoice) ?? [] as $candidate) {
            if (hash_equals($stored, $candidate)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string>|null */
    private function bindings(AcceptedOrderSnapshot $order, Invoice $invoice): ?array
    {
        if (! in_array($order->origin, ['fixed_request', 'digital', 'training'], true) || DB::getDriverName() !== 'pgsql' || $invoice->organization_id !== $order->organizationId
            || $invoice->legal_entity_id !== $order->sellerId || $invoice->account_id !== $order->accountId
            || $invoice->currency !== $order->currency || $invoice->issued_on->toDateString() < $order->buyerAcceptedOn
            || ! in_array($invoice->status, ['issued', 'partially_paid', 'paid'], true) || str_starts_with($invoice->reference, 'DRAFT-')
            || $order->minorUnits < 0 || $order->minorUnits > 4 || ! self::exact($order->net) || ! self::exact($order->tax)
            || ! self::exact($order->total) || ! self::exact($order->taxRate)
            || bccomp($order->total, '0', 4) <= 0 || bccomp(bcadd($order->net, $order->tax, 4), $order->total, 4) !== 0
            || bccomp($order->net, bcadd($order->net, '0', $order->minorUnits), 4) !== 0
            || bccomp($order->tax, bcadd($order->tax, '0', $order->minorUnits), 4) !== 0) {
            return null;
        }
        $lines = $invoice->lines()->where('organization_id', $order->organizationId)->limit(2)->get();
        $line = $lines->first();
        if ($lines->count() !== 1 || ! $line instanceof InvoiceLine || $line->offer_id !== $order->offerId
            || ! in_array($line->description, [$order->titleEn, $order->titleFr], true)
            || $line->quantity !== '1.000000' || $line->unit_price !== $order->net || $line->tax_rate !== '0.0000') {
            return null;
        }
        $frozen = DB::table('issued_invoice_tax_snapshots')->where('organization_id', $order->organizationId)
            ->where('legal_entity_id', $order->sellerId)->where('invoice_id', $invoice->id)->first();
        if ($frozen === null || $frozen->issued_reference !== $invoice->reference || $frozen->currency !== $order->currency
            || $frozen->issue_date !== $invoice->issued_on->toDateString()
            || $frozen->net !== $order->net || $frozen->tax !== $order->tax || $frozen->gross !== $order->total) {
            return null;
        }
        $application = DB::table('draft_invoice_tax_applications')->where('organization_id', $order->organizationId)
            ->where('legal_entity_id', $order->sellerId)->where('invoice_id', $invoice->id)->where('id', $frozen->application_id)->first();
        if ($application === null || (int) $application->line_id !== $line->id
            || $application->currency !== $order->currency || $application->issue_date !== $frozen->issue_date
            || $application->net !== $order->net || $application->tax !== $order->tax || $application->gross !== $order->total
            || $application->rate !== $order->taxRate || $application->quantity !== $line->quantity
            || $application->unit_price !== $line->unit_price) {
            return null;
        }
        $executionId = $application->automatic_execution_id === null ? null : (int) $application->automatic_execution_id;
        $execution = $executionId === null ? null : $this->automatic->find($order, $executionId);
        $automaticPolicy = $execution === null ? null : AutomaticCheckoutPolicy::query()->where('organization_id', $order->organizationId)->whereKey($execution->policy_id)->first();
        $link = OrderInvoiceBinding::query()->where('organization_id', $order->organizationId)->where('invoice_id', $invoice->id)->first(['automatic_execution_id']);
        if (($link !== null && $link->automatic_execution_id !== $executionId)
            || ($executionId === null && $application->applied_by === null)
            || ($executionId !== null && ($execution === null || $automaticPolicy === null || $automaticPolicy->activation_id !== (int) $application->activation_id || $application->applied_by !== null || $invoice->issued_on->toDateString() !== $execution->issue_date->toDateString()
                || $invoice->due_on->toDateString() !== $execution->due_date->toDateString()))) {
            return null;
        }
        $fingerprint = hash('sha256', json_encode([
            $invoice->id, $invoice->account_id, $invoice->project_id, $invoice->currency, $invoice->due_on->toDateString(),
            $line->id, $line->description, $line->offer_id, $line->quantity, $line->unit_price, $line->tax_rate,
        ], JSON_THROW_ON_ERROR));
        if (! hash_equals((string) $application->draft_fingerprint, $fingerprint)) {
            return null;
        }
        $policy = json_decode((string) $application->policy_evidence, true);
        if (! is_array($policy) || ($policy['algorithm'] ?? null) !== 'exclusive_net_line_v1'
            || ($policy['rounding_mode'] ?? null) !== 'half_up' || ($policy['rounding_scale'] ?? null) !== $order->minorUnits
            || ($policy['source_reference'] ?? null) !== $order->taxPolicy
            || ! is_int($policy['version_id'] ?? null) || ! is_int($policy['approval_id'] ?? null)
            || ! is_string($policy['review_fingerprint'] ?? null) || ! is_string($policy['source_revision'] ?? null)) {
            return null;
        }
        $activation = DB::table('reviewed_invoice_tax_activations')->where('organization_id', $order->organizationId)
            ->where('legal_entity_id', $order->sellerId)->where('id', $application->activation_id)->first();
        if ($activation === null || (int) $activation->version_id !== $policy['version_id']
            || (int) $activation->approval_id !== $policy['approval_id']
            || ! hash_equals((string) $activation->fingerprint, $policy['review_fingerprint'])
            || $activation->starts_on > $frozen->issue_date || $activation->ends_on < $frozen->issue_date) {
            return null;
        }
        $approval = $this->approvals->configurationState($order->organizationId, $policy['approval_id'], $policy['review_fingerprint']);
        if ($approval === null || $approval['status'] !== 'approved' || $approval['decidedAt'] === null) {
            return null;
        }

        // Explicit stable v1 field order is the historical persisted fixed-request JSON
        // shape. DTO additions must never silently change an existing evidence digest.
        $commercial = [
            'organizationId' => $order->organizationId, 'orderId' => $order->orderId, 'lineId' => $order->lineId,
            'reference' => $order->reference, 'accountId' => $order->accountId, 'sellerId' => $order->sellerId,
            'purchasePolicyId' => $order->purchasePolicyId, 'offerId' => $order->offerId, 'offerCode' => $order->offerCode,
            'publicationHash' => $order->publicationHash, 'fulfilment' => $order->fulfilment, 'currency' => $order->currency, 'minorUnits' => $order->minorUnits,
            'net' => $order->net, 'taxRate' => $order->taxRate, 'tax' => $order->tax, 'total' => $order->total,
            'taxPolicy' => $order->taxPolicy, 'titleEn' => $order->titleEn, 'titleFr' => $order->titleFr, 'scopeEn' => $order->scopeEn,
            'scopeFr' => $order->scopeFr, 'termsVersion' => $order->termsVersion, 'termsEn' => $order->termsEn, 'termsFr' => $order->termsFr,
            'acceptedAt' => $order->acceptedAt, 'buyerAcceptedOn' => $order->buyerAcceptedOn,
        ];
        $financial = [$invoice->id, $invoice->reference, $invoice->issued_on->toDateString(), $fingerprint, $frozen->id, $application->id, $policy];
        if ($order->origin === 'fixed_request') {
            return [
                hash('sha256', json_encode([$commercial, ...$financial], JSON_THROW_ON_ERROR)),
                // Accept the exact short-lived origin-appended fixed shape as well,
                // without rewriting its stored hash (other receipt evidence may bind it).
                hash('sha256', json_encode([$commercial + ['origin' => 'fixed_request'], ...$financial], JSON_THROW_ON_ERROR)),
            ];
        }

        if ($order->origin === 'training' && ($execution === null || $execution->purpose !== 'training')) {
            return null;
        }
        if ($execution !== null) {
            $version = $order->origin === 'training' ? 'order_invoice_automatic_training_v1' : 'order_invoice_automatic_v1';

            return [hash('sha256', json_encode([['version' => $version, 'execution' => $execution->id, 'execution_binding' => $execution->binding, 'commercial' => $commercial], ...$financial], JSON_THROW_ON_ERROR))];
        }

        // A digital origin must never be interchangeable with the legacy staff-recorded order.
        return [hash('sha256', json_encode([['version' => 'order_invoice_v2', 'origin' => 'digital', 'commercial' => $commercial], ...$financial], JSON_THROW_ON_ERROR))];
    }

    /** @phpstan-assert-if-true numeric-string $value */
    private static function exact(string $value): bool
    {
        return is_numeric($value) && preg_match('/^[0-9]{1,16}\.\d{4}$/D', $value) === 1;
    }
}
