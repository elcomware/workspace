<?php

namespace Modules\Sales\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property string $origin
 * @property array<string,mixed>|null $digital_delivery
 * @property int $sales_order_id
 * @property int $offer_id
 * @property int $purchase_policy_id
 * @property string $offer_code
 * @property string $publication_hash
 * @property string $fulfilment
 * @property string $title_en
 * @property string $title_fr
 * @property string $scope_en
 * @property string $scope_fr
 * @property string $terms_version
 * @property string $terms_en
 * @property string $terms_fr
 * @property Carbon $effective_from
 * @property Carbon|null $effective_to
 * @property string $tax_policy
 * @property string $net
 * @property string $tax_rate
 * @property string $tax
 * @property string $total
 */
#[Fillable(['organization_id', 'origin', 'digital_delivery', 'sales_order_id', 'offer_id', 'purchase_policy_id', 'offer_code', 'publication_hash', 'fulfilment', 'title_en', 'title_fr', 'scope_en', 'scope_fr', 'terms_version', 'terms_en', 'terms_fr', 'effective_from', 'effective_to', 'tax_policy', 'net', 'tax_rate', 'tax', 'total'])]
final class SalesOrderLine extends Model
{
    protected static function booted(): void
    {
        self::updating(function (): never {
            throw new \LogicException('Order line history is immutable.');
        });
        self::deleting(function (): never {
            throw new \LogicException('Order line history must be retained.');
        });
    }

    protected function casts(): array
    {
        return ['digital_delivery' => 'array', 'net' => 'decimal:4', 'tax_rate' => 'decimal:4', 'tax' => 'decimal:4', 'total' => 'decimal:4', 'effective_from' => 'date', 'effective_to' => 'date'];
    }
}
