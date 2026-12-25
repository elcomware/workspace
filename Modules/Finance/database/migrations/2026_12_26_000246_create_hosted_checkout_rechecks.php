<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hosted_checkout_rechecks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('reservation_id');
            $table->foreignId('session_id');
            $table->unsignedInteger('attempts');
            $table->timestampTz('last_checked_at');
            $table->timestampTz('next_check_at')->nullable();
            $table->string('last_status', 16);
            $table->unique(['organization_id', 'reservation_id'], 'hcrk_reservation_unique');
            $table->unique(['organization_id', 'session_id'], 'hcrk_session_unique');
            $table->index(['next_check_at', 'id'], 'hcrk_due_idx');
            $table->foreign(['organization_id', 'reservation_id'], 'hcrk_reservation_fk')->references(['organization_id', 'id'])->on('hosted_checkout_reservations')->restrictOnDelete();
            $table->foreign(['organization_id', 'session_id'], 'hcrk_session_fk')->references(['organization_id', 'id'])->on('hosted_checkout_sessions')->restrictOnDelete();
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE hosted_checkout_rechecks ADD CONSTRAINT hcrk_status_check CHECK (attempts > 0 AND last_status IN ('checking', 'unavailable', 'pending', 'completed', 'failed', 'cancelled') AND (next_check_at IS NULL OR next_check_at > last_checked_at))");
        }
    }

    public function down(): void
    {
        if (DB::table('hosted_checkout_rechecks')->exists()) {
            throw new RuntimeException('Hosted checkout recheck history must be preserved.');
        }
        Schema::dropIfExists('hosted_checkout_rechecks');
    }
};
