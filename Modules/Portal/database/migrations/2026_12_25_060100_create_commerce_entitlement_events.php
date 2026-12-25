<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('commerce_entitlement_grants')) {
            return;
        }
        Schema::create('commerce_entitlement_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('grant_id');
            $table->unsignedBigInteger('actor_id');
            $table->unsignedInteger('revision');
            $table->string('kind', 12);
            $table->unsignedBigInteger('hold_id')->nullable();
            $table->text('case_reason');
            $table->timestampTz('recorded_at', 6);
            $table->unique(['organization_id', 'grant_id', 'id'], 'commerce_entitlement_event_identity');
            $table->unique(['organization_id', 'grant_id', 'revision'], 'commerce_entitlement_event_revision');
            $table->unique(['organization_id', 'grant_id', 'hold_id'], 'commerce_entitlement_release_once');
            $table->index(['organization_id', 'actor_id'], 'commerce_entitlement_event_actor');
            $table->foreign(['organization_id', 'grant_id'], 'commerce_entitlement_event_grant_fk')->references(['organization_id', 'id'])->on('commerce_entitlement_grants')->restrictOnDelete();
            $table->foreign(['organization_id', 'actor_id'], 'commerce_entitlement_event_member_fk')->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
            $table->foreign(['organization_id', 'grant_id', 'hold_id'], 'commerce_entitlement_event_hold_fk')->references(['organization_id', 'grant_id', 'id'])->on('commerce_entitlement_events')->restrictOnDelete();
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE commerce_entitlement_events ADD CONSTRAINT commerce_entitlement_event_kind_check CHECK (revision > 0 AND kind IN ('hold', 'release', 'revoke') AND ((kind = 'release') = (hold_id IS NOT NULL)) AND char_length(case_reason) BETWEEN 1 AND 500)");
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('commerce_entitlement_events') && DB::table('commerce_entitlement_events')->exists()) {
            throw new RuntimeException('Retained entitlement restriction history prevents schema rollback.');
        }
        Schema::dropIfExists('commerce_entitlement_events');
    }
};
