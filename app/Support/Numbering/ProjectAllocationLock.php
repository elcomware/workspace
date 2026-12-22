<?php

namespace App\Support\Numbering;

use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use LogicException;

/** Shared ordering for project creation, contract intake and client scope edits. */
final class ProjectAllocationLock
{
    public static function acquire(int $organizationId): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Project allocation lock requires a transaction.');
        }
        $lock = Organization::query()->whereKey($organizationId);
        if (DB::connection()->getDriverName() === 'pgsql') {
            // Serializes allocators while allowing ordinary foreign-key readers.
            $lock->lock('for no key update')->firstOrFail();
        } else {
            $lock->lockForUpdate()->firstOrFail();
        }
    }
}
