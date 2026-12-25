<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hosted_checkout_capture_observations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('reservation_id');
            $table->foreignId('claim_id');
            $table->foreignId('preflight_id');
            $table->foreignId('session_id');
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('order_line_id');
            $table->foreignId('invoice_id');
            $table->unsignedBigInteger('seller_id');
            $table->unsignedBigInteger('account_id');
            $table->string('provider', 64);
            $table->string('merchant', 128);
            $table->string('mode', 32);
            $table->char('currency', 3);
            $table->unsignedSmallInteger('minor_units');
            $table->unsignedBigInteger('amount_minor');
            $table->string('capture_source_kind', 32);
            $table->char('capture_identity_digest', 64)->unique();
            $table->timestampTz('possible_capture_from');
            $table->timestampTz('observed_at');
            $table->timestampTz('provider_captured_at')->nullable();
            $table->string('timing_basis', 24);
            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'reservation_id'], 'hcco_reservation_unique');
            $table->unique(['organization_id', 'session_id'], 'hcco_session_unique');
            foreach (['reservation_id' => 'hosted_checkout_reservations', 'claim_id' => 'hosted_checkout_dispatch_claims', 'preflight_id' => 'hosted_checkout_dispatch_preflights', 'session_id' => 'hosted_checkout_sessions', 'invoice_id' => 'invoices'] as $column => $target) {
                if (! in_array($column, ['reservation_id', 'session_id'], true)) {
                    $table->index(['organization_id', $column], 'hcco_'.$column.'_idx');
                }
                $table->foreign(['organization_id', $column], 'hcco_'.$column.'_fk')->references(['organization_id', 'id'])->on($target)->restrictOnDelete();
            }
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE hosted_checkout_capture_observations ADD CONSTRAINT hcco_identity_check CHECK (capture_identity_digest ~ '^[a-f0-9]{64}$' AND capture_source_kind IN ('session_full_capture', 'provider_capture_reference') AND mode IN ('sandbox', 'live') AND currency ~ '^[A-Z]{3}$' AND minor_units BETWEEN 0 AND 4 AND amount_minor BETWEEN 1 AND 9007199254740991 AND order_id > 0 AND order_line_id > 0 AND seller_id > 0 AND account_id > 0)");
            DB::statement("ALTER TABLE hosted_checkout_capture_observations ADD CONSTRAINT hcco_timing_check CHECK (observed_at >= possible_capture_from AND ((timing_basis = 'verified_observed' AND provider_captured_at IS NULL) OR (timing_basis = 'provider_captured' AND provider_captured_at IS NOT NULL AND provider_captured_at >= possible_capture_from AND provider_captured_at <= observed_at)))");
        }
    }

    public function down(): void
    {
        if (DB::table('hosted_checkout_capture_observations')->exists()) {
            throw new RuntimeException('Verified provider capture observation history must be retained.');
        }
        Schema::dropIfExists('hosted_checkout_capture_observations');
    }
};
