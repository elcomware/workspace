<?php

namespace Modules\Operations\Actions;

use App\Contracts\Access\Approvals;
use App\Contracts\Access\AuditTrail;
use App\Contracts\Numbering\ReferenceNumbers;
use App\Contracts\Sales\ClientAccounts;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Operations\Models\PurchaseLine;
use Modules\Operations\Models\PurchaseOrder;

final class CreatePurchaseOrder
{
    public function __construct(
        private readonly AuditTrail $audit,
        private readonly Approvals $approvals,
        private readonly ClientAccounts $accounts,
        private readonly ReferenceNumbers $numbers,
    ) {}

    /**
     * @param  array{
     *     vendor_id: int,
     *     project_id: int|null,
     *     reference?: string|null,
     *     currency: string,
     *     ordered_on: string,
     *     lines: array<int, array{description: string, quantity: string|float|int, unit_price: string|float|int}>,
     * }  $data
     */
    public function handle(Organization $organization, Membership $actor, array $data): PurchaseOrder
    {
        if (! $this->accounts->exists($organization->id, $data['vendor_id'])) {
            throw ValidationException::withMessages(['vendor_id' => 'Vendor account does not belong to this organisation.']);
        }
        if ($data['lines'] === []) {
            throw ValidationException::withMessages(['lines' => 'Add at least one purchase order line.']);
        }

        return DB::transaction(function () use ($organization, $actor, $data): PurchaseOrder {
            $orderedOn = Carbon::parse($data['ordered_on'])->toDateString();
            $reference = isset($data['reference']) && trim($data['reference']) !== ''
                ? Str::upper(trim($data['reference']))
                : $this->numbers->next($organization->id, 'purchase_order', $orderedOn);
            $approvalId = $this->approvals->open($organization, $actor, 'Purchase order '.$reference);

            $order = PurchaseOrder::create([
                'organization_id' => $organization->id,
                'vendor_id' => $data['vendor_id'],
                'project_id' => $data['project_id'],
                'reference' => $reference,
                'approval_id' => $approvalId,
                'status' => 'draft',
                'currency' => Str::upper(trim($data['currency'])),
                'ordered_on' => $orderedOn,
            ]);

            foreach ($data['lines'] as $line) {
                $qty = (float) $line['quantity'];
                if ($qty <= 0) {
                    throw ValidationException::withMessages(['lines' => 'Quantity must be greater than zero.']);
                }
                PurchaseLine::create([
                    'organization_id' => $organization->id,
                    'order_id' => $order->id,
                    'description' => trim($line['description']),
                    'quantity' => number_format($qty, 6, '.', ''),
                    'unit_price' => number_format(max(0.0, (float) $line['unit_price']), 4, '.', ''),
                ]);
            }

            $this->audit->record($organization, $actor, 'operations.po.created', 'purchase_order', $order->id, [
                'reference' => $reference,
                'approval_id' => $approvalId,
            ]);

            return $order;
        });
    }
}
