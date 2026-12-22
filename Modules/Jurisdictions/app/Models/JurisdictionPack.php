<?php

namespace Modules\Jurisdictions\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $code
 * @property string $kind
 * @property string|null $parent_code
 * @property string $name
 * @property string|null $country
 * @property string|null $currency
 * @property string $framework
 * @property string $status
 * @property string|null $source
 * @property string|null $verified_by
 * @property Carbon|null $verified_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['code', 'kind', 'parent_code', 'name', 'country', 'currency', 'framework', 'status', 'source', 'verified_by', 'verified_at'])]
class JurisdictionPack extends Model
{
    public function referenceStatus(): string
    {
        return $this->status === 'verified' ? 'unverified_reference' : $this->status;
    }

    protected function casts(): array
    {
        return [
            'verified_at' => 'datetime',
        ];
    }
}
