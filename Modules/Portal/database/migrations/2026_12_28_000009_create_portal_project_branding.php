<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('portal_project_branding', function (Blueprint $table): void {
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('project_id');
            $table->foreignId('logo_version_id')->nullable();
            $table->foreignId('cover_version_id')->nullable();
            $table->unsignedInteger('revision')->default(0);
            $table->timestampsTz();
            $table->primary(['organization_id', 'project_id']);
            $table->foreign(['organization_id', 'project_id'])->references(['organization_id', 'id'])->on('projects')->cascadeOnDelete();
            foreach (['logo_version_id', 'cover_version_id'] as $column) {
                $table->index(['organization_id', $column]);
                $table->foreign(['organization_id', $column])->references(['organization_id', 'id'])->on('media_versions')->restrictOnDelete();
            }
        });
    }

    public function down(): void
    {
        DB::table('media_attachments')->where('mediable_type', 'project')->whereIn('collection', ['portal-brand:logo', 'portal-brand:cover'])->delete();
        Schema::dropIfExists('portal_project_branding');
    }
};
