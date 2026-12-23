<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('b4w_company_epochs', function (Blueprint $table): void {
            $table->foreignId('organization_id');
            $table->foreignId('plan_id');
            $table->smallInteger('year');
            $table->unsignedBigInteger('generation')->default(0);
            $table->primary(['organization_id', 'plan_id', 'year'], 'b4w_ce_pk');
            $table->foreign(['organization_id', 'plan_id'], 'b4w_ce_plan_fk')->references(['organization_id', 'id'])->on('strategic_plans')->restrictOnDelete();
        });
        Schema::create('b4w_company_publications', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('organization_id');
            $t->foreignId('plan_id');
            $t->smallInteger('year');
            $t->foreignId('version_id');
            $t->unsignedInteger('revision');
            $t->foreignId('previous_id')->nullable();
            $t->foreignId('published_by');
            $t->string('reason', 500);
            $t->jsonb('snapshot');
            $t->timestampTz('published_at')->useCurrent();
            $t->unique(['organization_id', 'plan_id', 'year', 'id'], 'b4w_cp_scope_unique');
            $t->unique(['organization_id', 'plan_id', 'year', 'revision'], 'b4w_cp_rev_unique');
            $t->index(['organization_id', 'plan_id', 'year', 'previous_id'], 'b4w_cp_prev_idx');
            $t->index(['organization_id', 'plan_id', 'year', 'version_id'], 'b4w_cp_version_idx');
            $t->index(['organization_id', 'published_by'], 'b4w_cp_actor_idx');
            $t->foreign(['organization_id', 'plan_id', 'year', 'version_id'], 'b4w_cp_version_fk')->references(['organization_id', 'plan_id', 'year', 'id'])->on('b4w_company_versions')->restrictOnDelete();
            $t->foreign(['organization_id', 'plan_id', 'year', 'previous_id'], 'b4w_cp_prev_fk')->references(['organization_id', 'plan_id', 'year', 'id'])->on('b4w_company_publications')->restrictOnDelete();
            $t->foreign(['organization_id', 'published_by'], 'b4w_cp_actor_fk')->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        // SQLite DROP with a self-referencing RESTRICT FK otherwise attempts
        // to delete referenced rows before dropping the whole table.
        Schema::withoutForeignKeyConstraints(fn () => Schema::dropIfExists('b4w_company_publications'));
        Schema::dropIfExists('b4w_company_epochs');
    }
};
