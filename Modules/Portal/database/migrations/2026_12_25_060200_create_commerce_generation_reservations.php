<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('commerce_entitlement_grants') || ! Schema::hasTable('commerce_entitlement_events')) {
            return;
        }
        Schema::create('commerce_generation_reservations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('grant_id');
            $table->uuid('request_id');
            $table->uuid('payload_id');
            $table->char('payload_digest', 64);
            $table->string('capability_key', 80);
            $table->string('capability_version', 100);
            $table->string('output_format', 80);
            $table->string('phase', 32);
            $table->timestampTz('reserved_at', 6);
            $table->unique(['organization_id', 'grant_id'], 'commerce_generation_one_per_grant');
            $table->foreign(['organization_id', 'grant_id'], 'commerce_generation_grant_fk')
                ->references(['organization_id', 'id'])->on('commerce_entitlement_grants')->restrictOnDelete();
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE commerce_generation_reservations ADD CONSTRAINT commerce_generation_reserved_check CHECK (phase = 'reserved' AND payload_digest ~ '^[a-f0-9]{64}$' AND char_length(capability_key) > 0 AND char_length(capability_version) > 0 AND char_length(output_format) > 0)");
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('commerce_generation_reservations') && DB::table('commerce_generation_reservations')->exists()) {
            throw new RuntimeException('Retained generation reservation prevents schema rollback.');
        }
        Schema::dropIfExists('commerce_generation_reservations');
    }
};
