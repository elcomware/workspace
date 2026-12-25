<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_orders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('account_id');
            $table->unsignedBigInteger('seller_id');
            $table->string('reference', 80);
            $table->uuid('request_id');
            $table->string('request_hash', 64);
            $table->char('currency', 3);
            $table->unsignedSmallInteger('minor_units');
            $table->decimal('net', 20, 4);
            $table->decimal('tax', 20, 4);
            $table->decimal('total', 20, 4);
            $table->string('status', 16);
            $table->unsignedInteger('revision')->default(1);
            $table->unsignedBigInteger('requested_by');
            $table->unsignedBigInteger('confirmed_by')->nullable();
            $table->timestampTz('confirmed_at')->nullable();
            $table->unsignedBigInteger('accepted_by')->nullable();
            $table->timestampTz('accepted_at')->nullable();
            $table->date('buyer_accepted_on')->nullable();
            $table->string('acceptance_reference', 160)->nullable();
            $table->unsignedBigInteger('cancelled_by')->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->string('cancellation_reason', 500)->nullable();
            $table->timestampsTz();
            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'reference']);
            $table->unique(['organization_id', 'request_id']);
            $table->index(['organization_id', 'account_id']);
            $table->index(['organization_id', 'status', 'created_at']);
            $table->index(['organization_id', 'seller_id']);
            $table->foreign(['organization_id', 'account_id'])->references(['organization_id', 'id'])->on('accounts')->restrictOnDelete();
            foreach (['requested_by', 'confirmed_by', 'accepted_by', 'cancelled_by'] as $actor) {
                $table->index(['organization_id', $actor]);
                $table->foreign(['organization_id', $actor])->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
            }
        });
        Schema::create('sales_order_lines', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('sales_order_id');
            $table->unsignedBigInteger('offer_id');
            $table->unsignedBigInteger('purchase_policy_id');
            $table->string('offer_code', 80);
            $table->string('publication_hash', 64);
            $table->string('fulfilment', 24);
            $table->string('title_en', 180);
            $table->string('title_fr', 180);
            $table->text('scope_en');
            $table->text('scope_fr');
            $table->string('terms_version', 100);
            $table->text('terms_en');
            $table->text('terms_fr');
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->string('tax_policy', 160);
            $table->decimal('net', 20, 4);
            $table->decimal('tax_rate', 7, 4);
            $table->decimal('tax', 20, 4);
            $table->decimal('total', 20, 4);
            $table->timestampsTz();
            $table->unique(['organization_id', 'id']);
            // One line per order in C1. No imaginary cart.
            $table->unique(['organization_id', 'sales_order_id']);
            $table->foreign(['organization_id', 'sales_order_id'])->references(['organization_id', 'id'])->on('sales_orders')->restrictOnDelete();
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE sales_orders ADD CONSTRAINT sales_orders_status_check CHECK (status IN ('requested','confirmed','accepted','cancelled') AND minor_units BETWEEN 0 AND 4 AND net >= 0 AND tax >= 0 AND total = net + tax AND revision >= 1)");
            DB::statement("ALTER TABLE sales_orders ADD CONSTRAINT sales_orders_acceptance_check CHECK ((status = 'accepted') = (accepted_by IS NOT NULL AND accepted_at IS NOT NULL AND buyer_accepted_on IS NOT NULL AND acceptance_reference IS NOT NULL))");
            DB::statement('ALTER TABLE sales_order_lines ADD CONSTRAINT sales_order_lines_amounts_check CHECK (net >= 0 AND tax >= 0 AND tax_rate >= 0 AND total = net + tax AND (effective_to IS NULL OR effective_to >= effective_from))');
        }
    }

    public function down(): void
    {
        if (DB::table('sales_orders')->exists() || DB::table('sales_order_lines')->exists()) {
            throw new RuntimeException('Orders must be preserved; a downgrade requires commercial records review.');
        }
        Schema::dropIfExists('sales_order_lines');
        Schema::dropIfExists('sales_orders');
    }
};
