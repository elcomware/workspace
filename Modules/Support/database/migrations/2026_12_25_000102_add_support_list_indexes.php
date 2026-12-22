<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tickets', function (Blueprint $table): void {
            $table->index(['organization_id', 'created_at', 'id'], 'tickets_org_created_order_idx');
        });
        Schema::table('tickets', function (Blueprint $table): void {
            $table->index(['organization_id', 'updated_at'], 'tickets_org_updated_order_idx');
        });
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table): void {
            $table->dropIndex('tickets_org_updated_order_idx');
        });
        Schema::table('tickets', function (Blueprint $table): void {
            $table->dropIndex('tickets_org_created_order_idx');
        });
    }
};
