<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hubspot_connections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->unique()->constrained()->cascadeOnDelete();
            $table->unique(['organization_id', 'id']);
            $table->unsignedBigInteger('generation')->default(0);
            $table->string('subject', 255)->nullable();
            $table->string('account_label', 254)->nullable();
            $table->text('access_token')->nullable();
            $table->text('refresh_token')->nullable();
            $table->timestampTz('access_expires_at')->nullable();
            $table->timestampTz('verified_at')->nullable();
            $table->timestampTz('disconnected_at')->nullable();
            $table->timestampsTz();
        });

        Schema::create('hubspot_oauth_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->unique(['organization_id', 'id']);
            $table->foreignId('membership_id');
            $table->foreign(['organization_id', 'membership_id'])->references(['organization_id', 'id'])->on('memberships')->cascadeOnDelete();
            $table->index(['organization_id', 'membership_id']);
            $table->char('state_digest', 64)->unique();
            $table->char('session_digest', 64);
            $table->unsignedBigInteger('generation');
            $table->timestampTz('expires_at')->index();
            $table->timestampTz('consumed_at')->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hubspot_oauth_attempts');
        Schema::dropIfExists('hubspot_connections');
    }
};
