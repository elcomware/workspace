<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hosted_checkout_dispatch_claims', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('reservation_id');
            // Preserve the commercial proof and claim after personal account deletion.
            $table->foreignId('buyer_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->index('buyer_user_id');
            $table->string('buyer_origin', 16);
            $table->string('proof_kind', 24);
            $table->string('proof_reference', 128);
            $table->unsignedBigInteger('order_line_id');
            $table->unsignedBigInteger('hold_revision');
            $table->timestampTz('claimed_at');
            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'reservation_id'], 'hcdc_reservation_unique');
            $table->foreign(['organization_id', 'reservation_id'], 'hcdc_reservation_fk')
                ->references(['organization_id', 'id'])->on('hosted_checkout_reservations')->restrictOnDelete();
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE hosted_checkout_dispatch_claims ADD CONSTRAINT hcdc_proof_check CHECK (order_line_id > 0 AND hold_revision >= 0 AND ((buyer_origin = 'fixed_request' AND proof_kind = 'fixed_binding' AND proof_reference ~ '^[1-9][0-9]{0,18}$') OR (buyer_origin = 'digital' AND proof_kind = 'digital_intent' AND proof_reference ~ '^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$')))");
        }
    }

    public function down(): void
    {
        if (DB::table('hosted_checkout_dispatch_claims')->exists() || DB::table('hosted_checkout_reservations')->where('state', '<>', 'reserved')->exists()) {
            throw new RuntimeException('Durable checkout dispatch claims must be retained.');
        }
        Schema::dropIfExists('hosted_checkout_dispatch_claims');
    }
};
