<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE order_receivable_policies DROP CONSTRAINT orp_commercial_scope_check');
            DB::statement("ALTER TABLE order_receivable_policies ADD CONSTRAINT orp_commercial_scope_check CHECK ((scope_key = 'legacy_service' AND scope_source_order_id IS NULL AND commercial_offer_id IS NULL AND commercial_policy_id IS NULL AND commercial_publication_hash IS NULL AND commercial_origin IS NULL AND commercial_fulfilment IS NULL) OR (scope_key ~ '^[0-9a-f]{64}$' AND scope_source_order_id IS NOT NULL AND scope_source_order_id > 0 AND commercial_offer_id IS NOT NULL AND commercial_offer_id > 0 AND commercial_policy_id IS NOT NULL AND commercial_policy_id > 0 AND commercial_publication_hash IS NOT NULL AND commercial_publication_hash ~ '^[0-9a-f]{64}$' AND commercial_origin IS NOT NULL AND commercial_fulfilment IS NOT NULL AND length(commercial_fulfilment) > 0 AND (commercial_origin IN ('fixed_request','digital') OR (commercial_origin = 'training' AND commercial_fulfilment = 'service'))))");
        }
    }

    public function down(): void
    {
        if (DB::table('order_receivable_policies')->where('commercial_origin', 'training')->exists()) {
            throw new RuntimeException('Reviewed training income mapping history must be retained.');
        }
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE order_receivable_policies DROP CONSTRAINT orp_commercial_scope_check');
            DB::statement("ALTER TABLE order_receivable_policies ADD CONSTRAINT orp_commercial_scope_check CHECK ((scope_key = 'legacy_service' AND scope_source_order_id IS NULL AND commercial_offer_id IS NULL AND commercial_policy_id IS NULL AND commercial_publication_hash IS NULL AND commercial_origin IS NULL AND commercial_fulfilment IS NULL) OR (scope_key ~ '^[0-9a-f]{64}$' AND scope_source_order_id IS NOT NULL AND scope_source_order_id > 0 AND commercial_offer_id IS NOT NULL AND commercial_offer_id > 0 AND commercial_policy_id IS NOT NULL AND commercial_policy_id > 0 AND commercial_publication_hash IS NOT NULL AND commercial_publication_hash ~ '^[0-9a-f]{64}$' AND commercial_origin IS NOT NULL AND commercial_origin IN ('fixed_request','digital') AND commercial_fulfilment IS NOT NULL AND length(commercial_fulfilment) > 0))");
        }
    }
};
