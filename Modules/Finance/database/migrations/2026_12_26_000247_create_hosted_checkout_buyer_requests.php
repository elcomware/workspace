<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hosted_checkout_sessions', function (Blueprint $table): void {
            // Historical encrypted URLs lack this exact binding and cannot be released.
            $table->string('hosted_url_binding', 64)->nullable();
        });
        Schema::create('hosted_checkout_buyer_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('reservation_id');
            $table->foreignId('buyer_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->index('buyer_user_id');
            $table->unsignedInteger('generation');
            $table->string('state', 16);
            $table->timestampTz('requested_at');
            $table->timestampTz('queued_at');
            $table->timestampTz('released_at')->nullable();
            $table->unique(['organization_id', 'reservation_id'], 'hcbr_reservation_unique');
            $table->foreign(['organization_id', 'reservation_id'], 'hcbr_reservation_fk')->references(['organization_id', 'id'])->on('hosted_checkout_reservations')->restrictOnDelete();
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE hosted_checkout_buyer_requests ADD CONSTRAINT hcbr_state_check CHECK (generation > 0 AND state IN ('queued','retry','finished'))");
            DB::statement("ALTER TABLE hosted_checkout_sessions ADD CONSTRAINT hcs_url_binding_check CHECK (hosted_url_binding IS NULL OR hosted_url_binding ~ '^[0-9a-f]{64}$')");
        }
    }

    public function down(): void
    {
        if (DB::table('hosted_checkout_buyer_requests')->exists() || DB::table('hosted_checkout_sessions')->whereNotNull('hosted_url_binding')->exists()) {
            throw new RuntimeException('Durable buyer checkout requests and URL evidence must be retained.');
        }
        Schema::dropIfExists('hosted_checkout_buyer_requests');
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE hosted_checkout_sessions DROP CONSTRAINT hcs_url_binding_check');
        }
        Schema::table('hosted_checkout_sessions', fn (Blueprint $table) => $table->dropColumn('hosted_url_binding'));
    }
};
