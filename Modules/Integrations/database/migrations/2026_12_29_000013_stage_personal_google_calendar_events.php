<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('personal_google_calendar_connections', function (Blueprint $table): void {
            $table->unsignedBigInteger('grant_generation')->nullable();
        });
        Schema::create('personal_calendar_event_maps', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id');
            $table->foreignId('connection_id');
            $table->unsignedBigInteger('occurrence_id');
            $table->unsignedBigInteger('generation');
            $table->char('event_id', 66)->unique();
            $table->unique(['organization_id', 'connection_id', 'occurrence_id'], 'pcal_map_owner_occurrence');
            $table->foreign(['organization_id', 'connection_id'], 'pcal_map_org_connection')
                ->references(['organization_id', 'id'])->on('personal_google_calendar_connections')->cascadeOnDelete();
        });
        Schema::create('personal_calendar_outbox', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('map_id')->constrained('personal_calendar_event_maps')->cascadeOnDelete();
            $table->unsignedBigInteger('local_version');
            $table->string('state', 16)->default('pending');
            $table->timestampsTz();
            $table->unique(['map_id', 'local_version'], 'pcal_outbox_map_version');
            $table->index(['state', 'id'], 'pcal_outbox_state_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('personal_calendar_outbox');
        Schema::dropIfExists('personal_calendar_event_maps');
        Schema::table('personal_google_calendar_connections', function (Blueprint $table): void {
            $table->dropColumn('grant_generation');
        });
    }
};
