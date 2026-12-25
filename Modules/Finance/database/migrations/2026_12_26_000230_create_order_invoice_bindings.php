<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_invoice_bindings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            // Opaque, re-resolved through the Sales contract; the Sales module is optional.
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('order_line_id');
            $table->foreignId('invoice_id');
            $table->foreignId('bound_by');
            $table->char('binding', 64);
            $table->timestampTz('bound_at');
            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'order_id'], 'oib_order_unique');
            $table->unique(['organization_id', 'invoice_id'], 'oib_invoice_unique');
            $table->unique(['organization_id', 'order_id', 'invoice_id'], 'oib_exact_link_key');
            $table->index(['organization_id', 'bound_by'], 'oib_actor_idx');
            // Only an invoice with an issued reviewed snapshot can be bound.
            $table->foreign(['organization_id', 'invoice_id'], 'oib_frozen_fk')->references(['organization_id', 'invoice_id'])->on('issued_invoice_tax_snapshots')->restrictOnDelete();
            $table->foreign(['organization_id', 'bound_by'], 'oib_actor_fk')->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('order_invoice_bindings')->exists()) {
            throw new RuntimeException('Order billing bindings must be retained.');
        }
        Schema::dropIfExists('order_invoice_bindings');
    }
};
