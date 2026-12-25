<?php

namespace Modules\Finance\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $order_id
 * @property int $order_line_id
 * @property int $invoice_id
 * @property int|null $bound_by
 * @property int|null $automatic_execution_id
 * @property string $binding
 * @property Carbon $bound_at
 */
#[Fillable(['organization_id', 'order_id', 'order_line_id', 'invoice_id', 'bound_by', 'automatic_execution_id', 'binding', 'bound_at'])]
final class OrderInvoiceBinding extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['bound_at' => 'datetime'];
    }
}
