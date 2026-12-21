<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accounts', function (Blueprint $table): void {
            $table->string('client_number', 40)->nullable()->after('name');
            $table->string('short_code', 4)->nullable()->after('client_number');
            $table->unique(['organization_id', 'client_number'], 'accounts_org_client_number_unique');
            $table->unique(['organization_id', 'short_code'], 'accounts_org_short_code_unique');
        });
    }

    public function down(): void
    {
        Schema::table('accounts', function (Blueprint $table): void {
            $table->dropUnique('accounts_org_client_number_unique');
            $table->dropUnique('accounts_org_short_code_unique');
            $table->dropColumn(['client_number', 'short_code']);
        });
    }
};
