<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('personal_google_calendar_connections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('membership_id');
            $table->unique(['organization_id', 'membership_id'], 'personal_calendar_member_unique');
            $table->unique(['organization_id', 'id'], 'personal_calendar_org_unique');
            $table->foreign(['organization_id', 'membership_id'], 'personal_calendar_member_fk')->references(['organization_id', 'id'])->on('memberships')->cascadeOnDelete();
            $table->unsignedBigInteger('generation')->default(0);
            $table->string('subject', 255)->nullable();
            $table->string('account_email', 254)->nullable();
            $table->text('access_token')->nullable();
            $table->text('refresh_token')->nullable();
            $table->timestampTz('access_expires_at')->nullable();
            $table->timestampTz('verified_at')->nullable();
            $table->char('state_digest', 64)->nullable()->unique();
            $table->char('session_digest', 64)->nullable();
            $table->text('verifier')->nullable();
            $table->timestampTz('attempt_expires_at')->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('personal_google_calendar_connections');
    }
};
