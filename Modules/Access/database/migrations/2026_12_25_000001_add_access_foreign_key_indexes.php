<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organization_contacts', function (Blueprint $table): void {
            $table->index(['organization_id', 'updated_by'], 'organization_contacts_org_updated_by_fk_idx');
        });
    }

    public function down(): void
    {
        Schema::table('organization_contacts', function (Blueprint $table): void {
            $table->dropIndex('organization_contacts_org_updated_by_fk_idx');
        });
    }
};
