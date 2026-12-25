<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Global infrastructure invariant, not organization business data.
        Schema::create('hosted_checkout_key_witness', function (Blueprint $table): void {
            $table->unsignedSmallInteger('id')->primary();
            $table->char('fingerprint', 64);
            $table->timestampTz('created_at');
        });
        Schema::create('hosted_checkout_sessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('reservation_id');
            $table->char('lookup_hmac', 64)->unique();
            $table->text('external_reference');
            $table->text('hosted_url');
            $table->timestampTz('recorded_at');
            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'reservation_id'], 'hcs_reservation_unique');
            $table->foreign(['organization_id', 'reservation_id'], 'hcs_reservation_fk')
                ->references(['organization_id', 'id'])->on('hosted_checkout_reservations')->restrictOnDelete();
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE hosted_checkout_key_witness ADD CONSTRAINT hckw_single_key CHECK (id = 1 AND fingerprint ~ '^[a-f0-9]{64}$')");
            DB::statement("ALTER TABLE hosted_checkout_sessions ADD CONSTRAINT hcs_digest_check CHECK (lookup_hmac ~ '^[a-f0-9]{64}$')");
            // A session-ready reservation is a recorded session, not a confirmed payment.
            DB::statement('ALTER TABLE hosted_checkout_reservations DROP CONSTRAINT hcr_state_check');
            DB::statement("ALTER TABLE hosted_checkout_reservations ADD CONSTRAINT hcr_state_check CHECK (state IN ('reserved', 'dispatching', 'session_ready', 'uncertain'))");
        }
    }

    public function down(): void
    {
        if (DB::table('hosted_checkout_sessions')->exists() || DB::table('hosted_checkout_key_witness')->exists()
            || DB::table('hosted_checkout_reservations')->where('state', '<>', 'reserved')->exists()) {
            throw new RuntimeException('Hosted checkout session and lookup evidence must be preserved.');
        }
        Schema::dropIfExists('hosted_checkout_sessions');
        Schema::dropIfExists('hosted_checkout_key_witness');
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE hosted_checkout_reservations DROP CONSTRAINT hcr_state_check');
            DB::statement("ALTER TABLE hosted_checkout_reservations ADD CONSTRAINT hcr_state_check CHECK (state = 'reserved')");
        }
    }
};
