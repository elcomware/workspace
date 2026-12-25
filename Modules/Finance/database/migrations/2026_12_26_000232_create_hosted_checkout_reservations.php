<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hosted_checkout_reservations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            // The Sales identifiers are opaque. The exact Finance binding is the FK authority.
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('order_line_id');
            $table->unsignedBigInteger('purchase_policy_id');
            $table->char('publication_hash', 64);
            $table->string('order_reference', 80);
            $table->foreignId('invoice_id');
            $table->unsignedBigInteger('account_id');
            $table->unsignedBigInteger('seller_id');
            $table->string('reference', 128)->unique();
            $table->string('provider', 64);
            $table->string('merchant', 128);
            $table->string('mode', 32);
            $table->char('currency', 3);
            $table->unsignedSmallInteger('minor_units');
            $table->decimal('order_total', 20, 4);
            $table->decimal('verified_received', 20, 4);
            $table->decimal('amount', 20, 4);
            $table->unsignedBigInteger('amount_minor');
            $table->string('state', 16);
            $table->foreignId('reserved_by');
            $table->timestampTz('reserved_at');
            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'order_id'], 'hcr_order_unique');
            $table->unique(['organization_id', 'invoice_id'], 'hcr_invoice_unique');
            $table->index(['organization_id', 'order_id', 'invoice_id'], 'hcr_binding_idx');
            $table->index(['organization_id', 'reserved_by'], 'hcr_actor_idx');
            $table->foreign(['organization_id', 'order_id', 'invoice_id'], 'hcr_binding_fk')
                ->references(['organization_id', 'order_id', 'invoice_id'])->on('order_invoice_bindings')->restrictOnDelete();
            $table->foreign(['organization_id', 'reserved_by'], 'hcr_actor_fk')
                ->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });
        if (DB::getDriverName() === 'pgsql') {
            // Only reservation is implemented. A later workflow must explicitly widen this state set.
            DB::statement("ALTER TABLE hosted_checkout_reservations ADD CONSTRAINT hcr_state_check CHECK (state = 'reserved')");
            DB::statement("ALTER TABLE hosted_checkout_reservations ADD CONSTRAINT hcr_amount_check CHECK (currency ~ '^[A-Z]{3}$' AND minor_units BETWEEN 0 AND 4 AND order_total > 0 AND verified_received >= 0 AND amount > 0 AND order_total = verified_received + amount AND order_total = trunc(order_total, minor_units::int) AND verified_received = trunc(verified_received, minor_units::int) AND amount_minor BETWEEN 1 AND 9007199254740991 AND amount_minor = amount * CASE minor_units WHEN 0 THEN 1 WHEN 1 THEN 10 WHEN 2 THEN 100 WHEN 3 THEN 1000 WHEN 4 THEN 10000 END)");
        }
    }

    public function down(): void
    {
        if (DB::table('hosted_checkout_reservations')->exists()) {
            throw new RuntimeException('Hosted checkout reservations must be retained.');
        }
        Schema::dropIfExists('hosted_checkout_reservations');
    }
};
