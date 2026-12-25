<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('learning_credentials', fn (Blueprint $table) => $table->unique(['organization_id', 'id'], 'learning_credential_tenant_identity'));
        Schema::create('learning_credential_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('credential_id');
            $table->unsignedBigInteger('actor_id');
            $table->unsignedBigInteger('related_credential_id')->nullable();
            $table->string('kind', 30);
            $table->string('reason', 1000);
            $table->timestampsTz();
            $table->unique(['organization_id', 'credential_id', 'kind'], 'learning_credential_event_once');
            $table->index(['organization_id', 'actor_id']);
            $table->index(['organization_id', 'related_credential_id']);
            $table->foreign(['organization_id', 'credential_id'], 'learning_credential_event_credential_fk')->references(['organization_id', 'id'])->on('learning_credentials')->restrictOnDelete();
            $table->foreign(['organization_id', 'related_credential_id'], 'learning_credential_event_related_fk')->references(['organization_id', 'id'])->on('learning_credentials')->restrictOnDelete();
            $table->foreign(['organization_id', 'actor_id'], 'learning_credential_event_actor_fk')->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE learning_credential_events ADD CONSTRAINT learning_credential_event_kind CHECK (kind IN ('replacement_requested','superseded','withdrawn'))");
        }
    }

    public function down(): void
    {
        if (DB::table('learning_credential_events')->exists()) {
            throw new RuntimeException('Credential lifecycle history exists; restore a reviewed backup before rollback.');
        }
        Schema::dropIfExists('learning_credential_events');
        Schema::table('learning_credentials', fn (Blueprint $table) => $table->dropUnique('learning_credential_tenant_identity'));
    }
};
