<?php

namespace Modules\Sales\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A note, call, meeting or message logged against an enquiry or opportunity.
 *
 * @property int $id
 * @property int $organization_id
 * @property int|null $enquiry_id
 * @property int|null $opportunity_id
 * @property int|null $author_id
 * @property string $author_name
 * @property string $kind
 * @property string $body
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Table('sales_activities')]
#[Fillable([
    'organization_id',
    'enquiry_id',
    'opportunity_id',
    'author_id',
    'author_name',
    'kind',
    'body',
])]
class Activity extends Model {}
