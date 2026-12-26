<?php

namespace App\Contracts\Portal;

use Illuminate\Database\Query\Builder;

/** Historical client account associations only, not current entitlement authority. */
interface ClientAccountRecordSource
{
    public const TAG = 'portal.client-account-records';

    /**
     * Each tenant-scoped query selects user_id, record_id and source (project, purchase or learning).
     * No identity fields, payment evidence, answers, marks or private resource links.
     *
     * @return list<Builder>
     */
    public function records(int $organizationId): array;
}
