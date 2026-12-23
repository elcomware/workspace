<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('personal_google_calendar_connections', function (Blueprint $table): void {
            $table->char('attempt_client_binding', 64)->nullable();
            $table->char('grant_client_binding', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('personal_google_calendar_connections', function (Blueprint $table): void {
            $table->dropColumn(['attempt_client_binding', 'grant_client_binding']);
        });
    }
};
