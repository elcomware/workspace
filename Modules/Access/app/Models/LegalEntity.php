<?php

namespace Modules\Access\Models;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property string $name
 * @property string|null $code
 * @property string $legal_form
 * @property string $country
 * @property string $currency
 * @property string $pack_code
 * @property int $fiscal_year_start_month
 * @property string|null $tax_id
 * @property string|null $registration_number
 * @property string|null $address
 * @property bool $is_primary
 * @property string $status
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'name', 'code', 'legal_form', 'country', 'currency', 'pack_code', 'fiscal_year_start_month', 'tax_id', 'registration_number', 'address', 'is_primary', 'status'])]
class LegalEntity extends Model
{
    /** @var list<string> */
    public const array LEGAL_FORMS = ['SA', 'SAS', 'SARL', 'SARLU', 'SNC', 'SCS', 'GIE', 'EI', 'OTHER'];

    protected static function booted(): void
    {
        static::creating(function (LegalEntity $entity): void {
            if ($entity->code === null || $entity->code === '') {
                $entity->code = self::nextCode((int) $entity->organization_id, (string) $entity->country);
            }
        });
    }

    /** The short code the numbering uses: the country plus a running number, for example TG1, TG2. */
    public static function nextCode(int $organizationId, string $country): string
    {
        $prefix = strtoupper($country);
        $highest = 0;
        foreach (static::query()->where('organization_id', $organizationId)->where('code', 'like', $prefix.'%')->pluck('code') as $code) {
            $suffix = substr((string) $code, strlen($prefix));
            if ($suffix !== '' && ctype_digit($suffix)) {
                $highest = max($highest, (int) $suffix);
            }
        }

        return $prefix.($highest + 1);
    }

    protected function casts(): array
    {
        return [
            'fiscal_year_start_month' => 'integer',
            'is_primary' => 'boolean',
        ];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
