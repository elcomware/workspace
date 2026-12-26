<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('portal_invitations', function (Blueprint $table): void {
            $table->string('issuer_permission', 64)->default('portal.manage');
        });
    }

    public function down(): void
    {
        // Retain provenance; an older application must not reinterpret canonical invitations.
    }
};
