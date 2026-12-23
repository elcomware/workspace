<?php

namespace Modules\Operations\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * @property int $id
 * @property int $revision
 * @property string $kind
 * @property int $submitted_by_user_id
 * @property int|null $last_confirmed_author_user_id
 */
final class SupplierIdentityAssertion extends Model
{
    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['organization_id', 'legal_entity_id', 'account_id', 'revision', 'previous_assertion_id', 'kind', 'reason_code', 'asserted_name', 'source_issuer_label', 'asserted_identity_ref', 'source_record_ref', 'source_version_ref', 'observed_on', 'submitted_by_member_id', 'submitted_by_user_id', 'last_confirmed_author_user_id', 'submitted_at'];

    protected static function booted(): void
    {
        self::updating(static fn () => throw new LogicException('Supplier identity assertions are immutable.'));
        self::deleting(static fn () => throw new LogicException('Supplier identity assertions are immutable.'));
    }
}
