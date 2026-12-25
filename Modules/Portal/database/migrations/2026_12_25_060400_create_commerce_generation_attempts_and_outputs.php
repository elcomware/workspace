<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('commerce_generation_reservations')) {
            return;
        }
        Schema::table('commerce_generation_reservations', function (Blueprint $table): void {
            $table->unique(['organization_id', 'grant_id', 'id'], 'generation_reservation_exact_identity');
        });
        Schema::create('commerce_generation_attempts', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('grant_id');
            $table->unsignedBigInteger('reservation_id');
            $table->uuid('execution_id');
            $table->string('phase', 32);
            $table->timestampTz('started_at', 6);
            $table->timestampTz('finished_at', 6)->nullable();
            $table->unique(['organization_id', 'grant_id', 'reservation_id', 'id'], 'generation_attempt_exact_identity');
            $table->unique(['organization_id', 'reservation_id'], 'generation_attempt_once');
            $table->unique(['organization_id', 'execution_id'], 'generation_execution_identity');
            $table->index(['phase', 'started_at', 'id'], 'generation_attempt_stale_index');
            $table->foreign(['organization_id', 'grant_id', 'reservation_id'], 'generation_attempt_reservation_fk')
                ->references(['organization_id', 'grant_id', 'id'])->on('commerce_generation_reservations')->restrictOnDelete();
        });
        Schema::create('commerce_generation_outputs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('grant_id');
            $table->unsignedBigInteger('reservation_id');
            $table->unsignedBigInteger('attempt_id');
            $table->string('format', 16);
            $table->char('sha256', 64);
            $table->unsignedInteger('byte_count');
            $table->text('encrypted_bytes')->nullable();
            $table->timestampTz('created_at', 6);
            $table->timestampTz('expires_at', 6);
            $table->timestampTz('purged_at', 6)->nullable();
            $table->unique(['organization_id', 'reservation_id'], 'generation_output_once');
            $table->index(['organization_id', 'grant_id', 'reservation_id', 'attempt_id'], 'generation_output_exact_attempt');
            $table->index(['expires_at', 'id'], 'generation_output_retention');
            $table->foreign(['organization_id', 'grant_id', 'reservation_id', 'attempt_id'], 'generation_output_attempt_fk')
                ->references(['organization_id', 'grant_id', 'reservation_id', 'id'])->on('commerce_generation_attempts')->restrictOnDelete();
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE commerce_generation_attempts ADD CONSTRAINT generation_attempt_phase_check CHECK (phase IN ('running','completed','uncertain','confirmed_no_output') AND ((phase = 'running') = (finished_at IS NULL)) AND (finished_at IS NULL OR finished_at >= started_at))");
            DB::statement("ALTER TABLE commerce_generation_outputs ADD CONSTRAINT generation_output_facts_check CHECK (format = 'html' AND byte_count BETWEEN 1 AND 8192 AND sha256 ~ '^[a-f0-9]{64}$' AND expires_at > created_at AND ((encrypted_bytes IS NULL) = (purged_at IS NOT NULL)))");
        }
    }

    public function down(): void
    {
        if ((Schema::hasTable('commerce_generation_attempts') && DB::table('commerce_generation_attempts')->exists())
            || (Schema::hasTable('commerce_generation_outputs') && DB::table('commerce_generation_outputs')->exists())) {
            throw new RuntimeException('Retained generation attempt/output history prevents schema rollback.');
        }
        if (Schema::hasTable('commerce_generation_attempts')) {
            Schema::dropIfExists('commerce_generation_outputs');
            Schema::dropIfExists('commerce_generation_attempts');
            Schema::table('commerce_generation_reservations', function (Blueprint $table): void {
                $table->dropUnique('generation_reservation_exact_identity');
            });
        }
    }
};
