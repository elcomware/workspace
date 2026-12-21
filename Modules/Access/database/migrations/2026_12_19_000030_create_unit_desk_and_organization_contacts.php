<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // SQLite rebuilds a table when foreign keys are added; views reading it
        // (media_usage) must be dropped first and recreated afterwards.
        $views = DB::getDriverName() === 'sqlite'
            ? DB::select("SELECT name, sql FROM sqlite_master WHERE type = 'view'")
            : [];
        foreach ($views as $view) {
            DB::statement('DROP VIEW IF EXISTS "'.$view->name.'"');
        }

        $this->apply();

        foreach ($views as $view) {
            DB::statement($view->sql);
        }
    }

    private function apply(): void
    {
        // Each business unit carries the desk wording the prototype shows: the
        // lead's title ("CEO"), what its actions are called ("Executive
        // decision") and a one-line charter.
        Schema::table('units', function (Blueprint $table): void {
            $table->string('officer_title', 60)->nullable();
            $table->string('action_kind', 60)->nullable();
            $table->string('charter', 300)->nullable();
        });

        // Unit work: actions a unit plans against its annual objectives, with a
        // review trail. Indicator (annual target) and project ids point into other modules and
        // are validated through core contracts, so they carry no foreign key.
        Schema::create('unit_actions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_id');
            $table->smallInteger('year');
            $table->unsignedBigInteger('indicator_id')->nullable();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->string('kind', 60);
            $table->string('title', 200);
            $table->foreignId('owner_id');
            $table->foreignId('reviewer_id');
            $table->date('due_on');
            $table->string('metric', 200);
            $table->decimal('target', 20, 4)->default(0);
            $table->decimal('actual', 20, 4)->default(0);
            $table->bigInteger('budget')->default(0);
            $table->text('note');
            $table->text('evidence')->nullable();
            $table->text('review_note')->nullable();
            $table->string('status', 24);
            $table->jsonb('trail');
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'unit_id', 'year']);
            $table->index(['organization_id', 'owner_id']);
            $table->index(['organization_id', 'reviewer_id']);
            $table->foreign(['organization_id', 'unit_id'])
                ->references(['organization_id', 'id'])
                ->on('units')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'owner_id'])
                ->references(['organization_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'reviewer_id'])
                ->references(['organization_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
        });

        // Public organisation and contact details, kept as a draft and a
        // published copy. Websites, proposals and invoices read the published one.
        Schema::create('organization_contacts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->unique()->constrained()->restrictOnDelete();
            $table->jsonb('draft');
            $table->jsonb('published');
            $table->foreignId('updated_by')->nullable();
            $table->timestampTz('published_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->foreign(['organization_id', 'updated_by'])
                ->references(['organization_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE unit_actions ADD CONSTRAINT unit_actions_status_check CHECK (status IN ('Planned','In progress','For review','Changes needed','Approved','Complete'))");
            DB::statement('ALTER TABLE unit_actions ADD CONSTRAINT unit_actions_reviewer_check CHECK (reviewer_id <> owner_id)');
            DB::statement('ALTER TABLE unit_actions ADD CONSTRAINT unit_actions_amounts_check CHECK (target >= 0 AND actual >= 0 AND budget >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('organization_contacts');
        Schema::dropIfExists('unit_actions');
        Schema::table('units', function (Blueprint $table): void {
            $table->dropColumn(['officer_title', 'action_kind', 'charter']);
        });
    }
};
