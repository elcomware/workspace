<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('learning_credentials', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('completion_record_id');
            $table->unsignedBigInteger('issued_by');
            $table->unsignedInteger('revision')->default(1);
            $table->ulid('reference')->unique();
            $table->string('template', 60);
            $table->string('state', 20);
            $table->json('snapshot');
            $table->timestampTz('issued_at');
            $table->string('storage_key', 220)->nullable();
            $table->string('checksum', 64)->nullable();
            $table->unsignedBigInteger('bytes')->nullable();
            $table->timestampsTz();
            $table->unique(['organization_id', 'completion_record_id', 'revision'], 'learning_credential_revision');
            $table->index(['organization_id', 'issued_by']);
            $table->foreign(['organization_id', 'completion_record_id'], 'learning_credential_record_fk')->references(['organization_id', 'id'])->on('learning_completion_records')->restrictOnDelete();
            $table->foreign(['organization_id', 'issued_by'], 'learning_credential_issuer_fk')->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE learning_credentials ADD CONSTRAINT learning_credential_state_check CHECK (revision > 0 AND state IN ('pending','ready','failed') AND ((state='ready' AND storage_key IS NOT NULL AND checksum IS NOT NULL AND bytes>0) OR (state!='ready' AND storage_key IS NULL AND checksum IS NULL AND bytes IS NULL)))");
        }
    }

    public function down(): void
    {
        if (DB::table('learning_credentials')->exists()) {
            throw new RuntimeException('Issued credentials are retained; restore a reviewed backup before rollback.');
        }
        Schema::dropIfExists('learning_credentials');
    }
};
