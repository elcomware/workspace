<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_orders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('vendor_id');
            $table->foreignId('project_id')->nullable();
            $table->string('reference', 64);
            $table->foreignId('approval_id');
            $table->string('status', 24);
            $table->char('currency', 3);
            $table->date('ordered_on');
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'reference']);
            $table->index(['organization_id', 'vendor_id']);
            $table->index(['organization_id', 'project_id']);
            $table->index(['organization_id', 'approval_id']);
            $table->foreign(['organization_id', 'vendor_id'])->references(['organization_id', 'id'])->on('accounts')->restrictOnDelete();
            $table->foreign(['organization_id', 'project_id'])->references(['organization_id', 'id'])->on('projects')->restrictOnDelete();
            $table->foreign(['organization_id', 'approval_id'])->references(['organization_id', 'id'])->on('approval_requests')->restrictOnDelete();
        });

        Schema::create('purchase_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_id');
            $table->string('description', 300);
            $table->decimal('quantity', 20, 6);
            $table->decimal('unit_price', 20, 4);
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'order_id']);
            $table->foreign(['organization_id', 'order_id'])->references(['organization_id', 'id'])->on('purchase_orders')->restrictOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE purchase_lines ADD CONSTRAINT purchase_lines_quantity_check CHECK (quantity > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_lines');
        Schema::dropIfExists('purchase_orders');
    }
};
