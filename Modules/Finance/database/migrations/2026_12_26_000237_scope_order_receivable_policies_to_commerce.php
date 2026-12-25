<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_receivable_policies', function (Blueprint $table): void {
            // Existing historical v1 service policy remains exactly the same protected digest.
            $table->string('scope_key', 64)->default('legacy_service');
            $table->unsignedBigInteger('scope_source_order_id')->nullable();
            $table->unsignedBigInteger('commercial_offer_id')->nullable();
            $table->unsignedBigInteger('commercial_policy_id')->nullable();
            $table->char('commercial_publication_hash', 64)->nullable();
            $table->string('commercial_origin', 24)->nullable();
            $table->string('commercial_fulfilment', 32)->nullable();
            $table->dropUnique('orp_version_key');
            $table->unique(['organization_id', 'legal_entity_id', 'activation_id', 'scope_key', 'version'], 'orp_scoped_version_key');
        });
        DB::statement('DROP INDEX orp_active_key');
        DB::statement("CREATE UNIQUE INDEX orp_scoped_active_key ON order_receivable_policies (organization_id, legal_entity_id, activation_id, scope_key) WHERE status IN ('pending','approved')");
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE order_receivable_policies ADD CONSTRAINT orp_commercial_scope_check CHECK ((scope_key = 'legacy_service' AND scope_source_order_id IS NULL AND commercial_offer_id IS NULL AND commercial_policy_id IS NULL AND commercial_publication_hash IS NULL AND commercial_origin IS NULL AND commercial_fulfilment IS NULL) OR (scope_key ~ '^[0-9a-f]{64}$' AND scope_source_order_id IS NOT NULL AND scope_source_order_id > 0 AND commercial_offer_id IS NOT NULL AND commercial_offer_id > 0 AND commercial_policy_id IS NOT NULL AND commercial_policy_id > 0 AND commercial_publication_hash IS NOT NULL AND commercial_publication_hash ~ '^[0-9a-f]{64}$' AND commercial_origin IS NOT NULL AND commercial_origin IN ('fixed_request','digital') AND commercial_fulfilment IS NOT NULL AND length(commercial_fulfilment) > 0))");
        }
    }

    public function down(): void
    {
        if (DB::table('order_receivable_policies')->where('scope_key', '<>', 'legacy_service')->exists()) {
            throw new RuntimeException('Reviewed commercial income mapping history must be retained.');
        }
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE order_receivable_policies DROP CONSTRAINT orp_commercial_scope_check');
        }
        DB::statement('DROP INDEX orp_scoped_active_key');
        Schema::table('order_receivable_policies', function (Blueprint $table): void {
            $table->dropUnique('orp_scoped_version_key');
            $table->dropColumn(['scope_key', 'scope_source_order_id', 'commercial_offer_id', 'commercial_policy_id', 'commercial_publication_hash', 'commercial_origin', 'commercial_fulfilment']);
            $table->unique(['organization_id', 'legal_entity_id', 'activation_id', 'version'], 'orp_version_key');
        });
        DB::statement("CREATE UNIQUE INDEX orp_active_key ON order_receivable_policies (organization_id, legal_entity_id, activation_id) WHERE status IN ('pending','approved')");
    }
};
