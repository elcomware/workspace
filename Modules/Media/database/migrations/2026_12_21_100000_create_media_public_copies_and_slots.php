<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Every file that exists on the public disk is recorded here; nothing else may live there.
        Schema::create('media_public_copies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('library_id')->constrained('media_libraries')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('media_items')->cascadeOnDelete();
            $table->foreignId('version_id')->constrained('media_versions')->cascadeOnDelete();
            $table->string('preset', 32);
            $table->string('public_path', 255)->unique();
            $table->string('media_type', 120);
            $table->unsignedBigInteger('bytes')->default(0);
            $table->unsignedInteger('width_px')->nullable();
            $table->unsignedInteger('height_px')->nullable();
            $table->char('sha256', 64)->nullable();
            $table->timestamps();
            $table->unique(['version_id', 'preset']);
            $table->index(['organization_id', 'item_id']);
        });

        // Stable keys (brand.logo.horizontal, site.image.studio, …) pointing at library items.
        Schema::create('media_slot_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('slot_key', 120);
            $table->foreignId('item_id')->constrained('media_items')->cascadeOnDelete();
            $table->unsignedBigInteger('assigned_by')->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'slot_key']);
            $table->index('item_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media_slot_assignments');
        Schema::dropIfExists('media_public_copies');
    }
};
