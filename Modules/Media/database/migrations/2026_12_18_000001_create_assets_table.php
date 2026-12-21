<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('disk', 48);
            $table->string('object_key', 512);
            $table->string('original_name', 255);
            $table->string('media_type', 127);
            $table->bigInteger('bytes');
            $table->char('sha256', 64);
            $table->string('scan_status', 24);
            $table->foreignId('uploaded_by')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'disk', 'object_key']);
            $table->index(['organization_id', 'uploaded_by']);
            $table->index(['organization_id', 'sha256', 'bytes'], 'media_hash');
            $table->foreign(['organization_id', 'uploaded_by'])
                ->references(['organization_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE assets ADD CONSTRAINT assets_bytes_check CHECK (bytes >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('assets');
    }
};
