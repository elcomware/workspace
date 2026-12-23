<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('personal_calendar_event_maps', function (Blueprint $table): void {
            $table->char('owner_marker', 64)->nullable();
            $table->unsignedBigInteger('provision_id')->nullable()->index();
            $table->string('last_etag', 242)->nullable();
            $table->unsignedBigInteger('confirmed_version')->nullable();
        });
        Schema::table('personal_calendar_outbox', function (Blueprint $table): void {
            $table->char('lease_digest', 64)->nullable()->unique();
            $table->timestampTz('lease_expires_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('personal_calendar_outbox', function (Blueprint $table): void {
            $table->dropUnique(['lease_digest']);
            $table->dropColumn(['lease_digest', 'lease_expires_at']);
        });
        Schema::table('personal_calendar_event_maps', function (Blueprint $table): void {
            $table->dropIndex(['provision_id']);
            $table->dropColumn(['owner_marker', 'provision_id', 'last_etag', 'confirmed_version']);
        });
    }
};
