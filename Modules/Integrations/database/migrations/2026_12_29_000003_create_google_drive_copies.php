<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('google_drive_copies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('subject', 255);
            $table->unsignedBigInteger('version_id');
            $table->unsignedBigInteger('asset_id');
            $table->char('sha256', 64);
            $table->string('remote_id', 128);
            $table->timestampTz('completed_at')->nullable();
            $table->timestampsTz();
            $table->unique(['organization_id', 'subject', 'version_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('google_drive_copies');
    }
};
