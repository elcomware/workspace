<?php

namespace Modules\Portal\Services\Commerce;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Portal\Models\CommerceEntitlementGrant;
use Modules\Portal\Services\Commerce\Lifecycle\EntitlementRestrictions;

/** One bounded append-only history, read after the organization/grant locks. Unknown/corrupt is unavailable. */
final class EntitlementRestrictionHistory
{
    public const LIMIT = 500;

    /** @return array{revision:int,holds:list<int>,restrictions:EntitlementRestrictions}|null */
    public function read(CommerceEntitlementGrant $grant): ?array
    {
        if (! Schema::hasTable('commerce_entitlement_events')) {
            return null;
        }
        $events = DB::table('commerce_entitlement_events')->where('organization_id', $grant->organization_id)
            ->where('grant_id', $grant->id)->orderBy('revision')->limit(self::LIMIT + 1)->get(['id', 'revision', 'kind', 'hold_id']);
        if ($events->count() > self::LIMIT) {
            return null;
        }
        $revision = 0;
        $holds = [];
        $revoked = false;
        foreach ($events as $event) {
            if ((int) $event->revision !== ++$revision || $revoked) {
                return null;
            }
            $id = (int) $event->id;
            $hold = $event->hold_id === null ? null : (int) $event->hold_id;
            if ($event->kind === 'hold' && $hold === null) {
                $holds[] = $id;
            } elseif ($event->kind === 'release' && in_array($hold, $holds, true)) {
                $holds = array_values(array_filter($holds, static fn (int $item): bool => $item !== $hold));
            } elseif ($event->kind === 'revoke' && $hold === null) {
                $revoked = true;
            } else {
                return null;
            }
        }

        return ['revision' => $revision, 'holds' => $holds, 'restrictions' => new EntitlementRestrictions(array_map('strval', $holds), $revoked)];
    }
}
