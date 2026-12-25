<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Operational retry marker only; immutable observation, posting and grant remain separate.
        Schema::create('provider_capture_completion_states', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('observation_id');
            $table->string('state', 32);
            $table->unsignedSmallInteger('attempts');
            $table->timestampTz('last_attempt_at');
            $table->timestampTz('retry_after')->nullable();
            $table->unique(['organization_id', 'observation_id'], 'pccs_observation_once');
            $table->index(['state', 'retry_after', 'attempts'], 'pccs_retry_idx');
            $table->foreign(['organization_id', 'observation_id'], 'pccs_observation_fk')->references(['organization_id', 'id'])->on('hosted_checkout_capture_observations')->restrictOnDelete();
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE provider_capture_completion_states ADD CONSTRAINT pccs_state_check CHECK (attempts BETWEEN 1 AND 100 AND state IN ('unavailable','awaiting_provider','observed_needs_review','settled','settled_delivery_held','fulfilled','retry_required') AND ((state = 'retry_required' AND retry_after IS NOT NULL) OR (state <> 'retry_required' AND retry_after IS NULL)))");
        }
    }

    public function down(): void
    {
        if (DB::table('provider_capture_completion_states')->exists()) {
            throw new RuntimeException('Verified checkout completion recovery history must be retained.');
        }
        Schema::dropIfExists('provider_capture_completion_states');
    }
};
