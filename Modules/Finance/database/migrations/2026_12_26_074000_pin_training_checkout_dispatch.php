<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hosted_checkout_dispatch_preflights', function (Blueprint $table): void {
            $table->char('training_consent_digest', 64)->nullable();
            $table->char('training_seat_digest', 64)->nullable();
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE hosted_checkout_dispatch_claims DROP CONSTRAINT hcdc_proof_check');
            DB::statement("ALTER TABLE hosted_checkout_dispatch_claims ADD CONSTRAINT hcdc_proof_check CHECK (order_line_id > 0 AND hold_revision >= 0 AND ((buyer_origin = 'fixed_request' AND proof_kind = 'fixed_binding' AND proof_reference ~ '^[1-9][0-9]{0,18}$') OR (((buyer_origin = 'digital' AND proof_kind = 'digital_intent') OR (buyer_origin = 'training' AND proof_kind = 'training_intent')) AND proof_reference ~ '^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$')))");
            DB::statement("ALTER TABLE hosted_checkout_dispatch_preflights ADD CONSTRAINT hcdp_training_check CHECK ((training_consent_digest IS NULL AND training_seat_digest IS NULL) OR (training_consent_digest IS NOT NULL AND training_seat_digest IS NOT NULL AND training_consent_digest ~ '^[a-f0-9]{64}$' AND training_seat_digest ~ '^[a-f0-9]{64}$' AND digital_snapshot_digest IS NULL AND digital_window_digest IS NULL AND release_readiness_id IS NULL))");
        }
    }

    public function down(): void
    {
        if (DB::table('hosted_checkout_dispatch_claims')->where('buyer_origin', 'training')->exists() || DB::table('hosted_checkout_dispatch_preflights')->whereNotNull('training_seat_digest')->exists()) {
            throw new RuntimeException('Training checkout dispatch evidence must be retained.');
        }
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE hosted_checkout_dispatch_preflights DROP CONSTRAINT hcdp_training_check');
            DB::statement('ALTER TABLE hosted_checkout_dispatch_claims DROP CONSTRAINT hcdc_proof_check');
            DB::statement("ALTER TABLE hosted_checkout_dispatch_claims ADD CONSTRAINT hcdc_proof_check CHECK (order_line_id > 0 AND hold_revision >= 0 AND ((buyer_origin = 'fixed_request' AND proof_kind = 'fixed_binding' AND proof_reference ~ '^[1-9][0-9]{0,18}$') OR (buyer_origin = 'digital' AND proof_kind = 'digital_intent' AND proof_reference ~ '^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$')))");
        }
        Schema::table('hosted_checkout_dispatch_preflights', function (Blueprint $table): void {
            $table->dropColumn(['training_consent_digest', 'training_seat_digest']);
        });
    }
};
