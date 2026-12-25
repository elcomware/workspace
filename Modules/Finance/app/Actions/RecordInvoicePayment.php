<?php

namespace Modules\Finance\Actions;

use App\Contracts\Numbering\ReferenceNumbers;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Models\Invoice;
use Modules\Finance\Models\Payment;
use Modules\Finance\Models\VerifiedReceipt;
use Modules\Finance\Services\OrderReceiptAuthority;
use Modules\Finance\Services\SettlementAmount;

/** Legacy receipt recording. This is not independently verified settlement authority. */
final class RecordInvoicePayment
{
    public function __construct(
        private readonly AllocatePayment $allocate,
        private readonly ReferenceNumbers $numbers,
        private readonly OrderReceiptAuthority $orderReceipts,
    ) {}

    /** @param array{amount: float|int|string, date: string, reference?: string|null} $data */
    public function handle(Organization $organization, Membership $actor, Invoice $invoice, array $data): Payment
    {
        if ($invoice->organization_id !== $organization->id || $actor->organization_id !== $organization->id) {
            throw ValidationException::withMessages(['amount' => __('The balance has changed. Review this invoice again.')]);
        }
        $amount = SettlementAmount::positive($data['amount']);
        $external = isset($data['reference']) && trim($data['reference']) !== '' ? trim($data['reference']) : null;
        if ($external !== null && mb_strlen($external) > 80) {
            throw ValidationException::withMessages(['reference' => __('The payment reference is too long.')]);
        }

        return DB::transaction(function () use ($organization, $actor, $invoice, $data, $external, $amount): Payment {
            // Lock a common tenant row before checking a reference: concurrent submissions
            // for different invoices cannot both allocate the same legacy receipt identity.
            Organization::query()->whereKey($organization->id)->lockForUpdate()->firstOrFail();
            $locked = Invoice::query()->where('organization_id', $organization->id)->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            if ($this->orderReceipts->bound($locked)) {
                throw ValidationException::withMessages(['amount' => __('The receipt needs independent evidence matching this order and buyer.')]);
            }
            if ($external !== null) {
                $verifiedReference = VerifiedReceipt::query()->where('verified_receipts.organization_id', $organization->id)
                    ->join('bank_transactions', function ($join): void {
                        $join->on('bank_transactions.organization_id', '=', 'verified_receipts.organization_id')
                            ->on('bank_transactions.id', '=', 'verified_receipts.bank_transaction_id');
                    })->whereRaw('lower(trim(bank_transactions.reference)) = lower(?)', [$external])->exists();
                if ($verifiedReference) {
                    throw ValidationException::withMessages(['reference' => __('This payment reference is already recorded.')]);
                }
                $existing = Payment::query()->where('organization_id', $organization->id)
                    ->whereRaw('lower(trim(external_reference)) = lower(?)', [$external])->with('allocations')->first();
                if ($existing !== null) {
                    $allocation = $existing->allocations->first();
                    if ($existing->entry_id === null && $existing->account_id === $locked->account_id && $existing->currency === $locked->currency
                        && $existing->legal_entity_id === $locked->legal_entity_id && $existing->amount === $amount && $existing->paid_on->toDateString() === $data['date']
                        && $existing->allocations->count() === 1 && $allocation?->invoice_id === $locked->id && $allocation->amount === $amount) {
                        return $existing;
                    }
                    throw ValidationException::withMessages(['reference' => 'This payment reference is already recorded.']);
                }
            }
            if (! in_array($locked->status, ['issued', 'partially_paid'], true)) {
                throw ValidationException::withMessages(['amount' => 'The balance has changed. Review this invoice again.']);
            }
            $payment = Payment::create([
                'organization_id' => $organization->id,
                'legal_entity_id' => $locked->legal_entity_id,
                'account_id' => $locked->account_id,
                'reference' => $this->numbers->next($organization->id, 'receipt', $data['date']),
                'external_reference' => $external,
                'paid_on' => $data['date'],
                'method' => 'bank',
                'currency' => $locked->currency,
                'amount' => $amount,
                'entry_id' => null,
                'recorded_by' => $actor->id,
            ]);
            $this->allocate->handle($organization, $actor, $payment, $locked, $amount);

            return $payment;
        });
    }
}
