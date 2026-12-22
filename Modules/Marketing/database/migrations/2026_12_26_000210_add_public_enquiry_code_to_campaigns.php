<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campaigns', function (Blueprint $table): void {
            $table->uuid('public_enquiry_code')->nullable();
            $table->unique(['organization_id', 'public_enquiry_code'], 'campaigns_org_public_enquiry_code_unique');
        });
    }

    public function down(): void
    {
        Schema::table('campaigns', function (Blueprint $table): void {
            $table->dropUnique('campaigns_org_public_enquiry_code_unique');
            $table->dropColumn('public_enquiry_code');
        });
    }
};
