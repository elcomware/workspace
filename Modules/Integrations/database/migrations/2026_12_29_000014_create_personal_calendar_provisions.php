<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('personal_calendar_provisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id');
            $table->foreignId('connection_id');
            $table->unsignedBigInteger('generation');
            $table->char('client_binding', 64);
            $table->char('subject_fingerprint', 64);
            $table->string('state', 20);
            $table->char('attempt_digest', 64)->nullable()->unique();
            $table->timestampTz('sending_at')->nullable();
            $table->timestampTz('dispatched_at')->nullable();
            $table->timestampTz('finished_at')->nullable();
            $table->string('provider_calendar_id', 254)->nullable();
            $table->timestampsTz();
            $table->unique(['organization_id', 'connection_id'], 'pcal_provision_connection_unique');
            $table->foreign(['organization_id', 'connection_id'], 'pcal_provision_org_connection')
                ->references(['organization_id', 'id'])->on('personal_google_calendar_connections')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('personal_calendar_provisions');
    }
};
