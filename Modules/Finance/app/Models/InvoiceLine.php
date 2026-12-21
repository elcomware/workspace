<?php

namespace Modules\Finance\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $invoice_id
 * @property string $description
 * @property int|null $offer_id
 * @property string $quantity
 * @property string $unit_price
 * @property string $tax_rate
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'invoice_id', 'description', 'offer_id', 'quantity', 'unit_price', 'tax_rate'])]
class InvoiceLine extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['quantity' => 'decimal:6', 'unit_price' => 'decimal:4', 'tax_rate' => 'decimal:4'];
    }

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
