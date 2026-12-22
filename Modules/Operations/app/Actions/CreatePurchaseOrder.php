<?php

namespace Modules\Operations\Actions;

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

            $order = PurchaseOrder::create([
                'organization_id' => $organization->id,
                'vendor_id' => $data['vendor_id'],
                'project_id' => $data['project_id'],
                'reference' => $reference,
                'approval_id' => null,
                'status' => 'draft',
                'currency' => Str::upper(trim($data['currency'])),
                'ordered_on' => $orderedOn,
            ]);

            foreach ($data['lines'] as $line) {
                $qty = self::fixedDecimal($line['quantity'], 14, 6);
                $price = self::fixedDecimal($line['unit_price'], 16, 4);
                if (! preg_match('/[1-9]/', $qty)) {
                    throw ValidationException::withMessages(['lines' => __('Quantity must be greater than zero.')]);
                }
                PurchaseLine::create([
                    'organization_id' => $organization->id,
                    'order_id' => $order->id,
                    'description' => trim($line['description']),
                    'quantity' => $qty,
                    'unit_price' => $price,
                ]);
            }

            $this->audit->record($organization, $actor, 'operations.po.created', 'purchase_order', $order->id, [
                'reference' => $reference,
                'approval_id' => null,
            ]);

            return $order;
        });
    }

    private static function fixedDecimal(string|float|int $value, int $wholeDigits, int $scale): string
    {
        $raw = trim((string) $value);
        if (! preg_match('/^(\d+)(?:\.(\d+))?$/D', $raw, $parts)) {
            throw ValidationException::withMessages(['lines' => __('Enter a valid non-negative decimal.')]);
        }
        $whole = ltrim($parts[1], '0') ?: '0';
        $fraction = $parts[2] ?? '';
        if (strlen($whole) > $wholeDigits || strlen($fraction) > $scale) {
            throw ValidationException::withMessages(['lines' => __('The quantity or unit price exceeds the supported precision.')]);
        }

        return $whole.'.'.str_pad($fraction, $scale, '0');
    }
}
