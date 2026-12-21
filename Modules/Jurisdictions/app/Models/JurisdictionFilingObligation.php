<?php

namespace Modules\Jurisdictions\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $pack_code
 * @property string $code
 * @property string $name
 * @property string|null $authority
 * @property string $frequency
 * @property string|null $due_rule
 * @property string|null $source
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['pack_code', 'code', 'name', 'authority', 'frequency', 'due_rule', 'source'])]
class JurisdictionFilingObligation extends Model {}
