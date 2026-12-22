<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('enquiries', function (Blueprint $table): void {
            $table->jsonb('attribution')->nullable();
            $table->uuid('public_request_id')->nullable();
            $table->string('public_request_digest', 64)->nullable();
            $table->unique(['organization_id', 'public_request_id'], 'enquiries_org_public_request_unique');
        });
    }

    public function down(): void
    {
        Schema::table('enquiries', function (Blueprint $table): void {
            $table->dropUnique('enquiries_org_public_request_unique');
            $table->dropColumn(['attribution', 'public_request_id', 'public_request_digest']);
        });
    }
};
