<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('review_templates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->jsonb('draft_definition')->nullable();
            $table->unsignedInteger('draft_revision')->default(0);
            $table->foreignId('created_by');
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();
            $table->unique(['organization_id', 'id'], 'review_template_org_id_unique');
            $table->index(['organization_id', 'created_by'], 'review_template_creator_idx');
            $table->foreign(['organization_id', 'created_by'], 'review_template_creator_fk')->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });
        Schema::create('review_template_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('template_id');
            $table->unsignedInteger('version');
            $table->jsonb('definition');
            $table->foreignId('published_by');
            $table->timestampTz('published_at');
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['organization_id', 'id'], 'review_template_version_org_id_unique');
            $table->unique(['organization_id', 'template_id', 'version'], 'review_template_version_unique');
            $table->index(['organization_id', 'published_by'], 'review_template_publisher_idx');
            $table->foreign(['organization_id', 'template_id'], 'review_template_version_template_fk')->references(['organization_id', 'id'])->on('review_templates')->restrictOnDelete();
            $table->foreign(['organization_id', 'published_by'], 'review_template_publisher_fk')->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE review_template_versions ADD CONSTRAINT review_template_version_positive CHECK (version > 0)');
            DB::statement('ALTER TABLE review_templates ADD CONSTRAINT review_template_revision_nonnegative CHECK (draft_revision >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('review_template_versions');
        Schema::dropIfExists('review_templates');
    }
};
