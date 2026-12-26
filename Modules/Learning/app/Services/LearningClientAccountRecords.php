<?php

namespace Modules\Learning\Services;

use App\Contracts\Portal\ClientAccountRecordSource;
use Illuminate\Support\Facades\DB;

final class LearningClientAccountRecords implements ClientAccountRecordSource
{
    public function records(int $organizationId): array
    {
        return [
            DB::table('learning_registrations')->where('organization_id', $organizationId)->selectRaw("user_id, id as record_id, 'learning' as source"),
            DB::table('learning_checkout_intents')->where('organization_id', $organizationId)->whereNotNull('buyer_user_id')->whereNotNull('consumed_order_id')
                ->selectRaw("buyer_user_id as user_id, consumed_order_id as record_id, 'purchase' as source"),
        ];
    }
}
