<?php

namespace Modules\Payroll\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property string $code
 * @property string $label
 * @property string $category
 * @property string $payer
 * @property bool $taxable
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'code', 'label', 'category', 'payer', 'taxable'])]
class PayComponent extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['taxable' => 'boolean'];
    }
}
