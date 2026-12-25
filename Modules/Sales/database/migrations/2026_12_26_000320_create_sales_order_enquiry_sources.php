<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_order_enquiry_sources', function (Blueprint $table): void {
            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('enquiry_id');
            $table->unsignedBigInteger('sales_order_id');
            $table->timestampTz('created_at');
            $table->primary(['organization_id', 'enquiry_id']);
            $table->unique(['organization_id', 'sales_order_id']);
            $table->foreign(['organization_id', 'enquiry_id'])->references(['organization_id', 'enquiry_id'])->on('enquiry_fixed_requests')->restrictOnDelete();
            $table->foreign(['organization_id', 'sales_order_id'])->references(['organization_id', 'id'])->on('sales_orders')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('sales_order_enquiry_sources')->exists()) {
            throw new RuntimeException('Reviewed request to order history cannot be discarded by rollback.');
        }
        Schema::dropIfExists('sales_order_enquiry_sources');
    }
};
