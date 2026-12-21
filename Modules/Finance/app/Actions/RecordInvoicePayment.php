<?php

namespace Modules\Finance\Actions;

use App\Contracts\Numbering\ReferenceNumbers;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Models\Invoice;
use Modules\Finance\Models\Payment;

/** Records a receipt against one issued invoice and allocates it in full. */
final class RecordInvoicePayment
{
    public function __construct(
        private readonly AllocatePayment $allocate,
        private readonly ReferenceNumbers $numbers,
    ) {}

    /** @param  array{amount: float|int|string, date: string, reference?: string|null}  $data  `reference` is what the payer wrote (a transfer reference): it is kept as the external reference; the receipt number is always generated */
    public function handle(Organization $organization, Membership $actor, Invoice $invoice, array $data): Payment
    {
        if ($invoice->organization_id !== $organization->id || ! in_array($invoice->status, ['issued', 'partially_paid'], true)) {
            throw ValidationException::withMessages(['amount' => 'The balance has changed. Review this invoice again.']);
        }
        $external = isset($data['reference']) && trim($data['reference']) !== '' ? mb_substr(trim($data['reference']), 0, 80) : null;
        if ($external !== null && Payment::query()->where('organization_id', $organization->id)->whereRaw('lower(external_reference) = ?', [mb_strtolower($external)])->exists()) {
            throw ValidationException::withMessages(['reference' => 'This payment reference is already recorded.']);
        }

        return DB::transaction(function () use ($organization, $actor, $invoice, $data, $external): Payment {
            $payment = Payment::create([
                'organization_id' => $organization->id,
                'account_id' => $invoice->account_id,
                'reference' => $this->numbers->next($organization->id, 'receipt', $data['date']),
                'external_reference' => $external,
                'paid_on' => $data['date'],
                'method' => 'bank',
                'currency' => $invoice->currency,
                'amount' => number_format((float) $data['amount'], 4, '.', ''),
                'entry_id' => null,
                'recorded_by' => $actor->id,
            ]);
            $this->allocate->handle($organization, $actor, $payment, $invoice, (float) $data['amount']);

            return $payment;
        });
    }
}
