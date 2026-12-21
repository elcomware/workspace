<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Annual reviews as the office runs them: one appraisal per colleague and
 * year, three weighted reviewers (self, peer, manager), five rating labels,
 * personal or plan-linked objectives, notes-and-files evidence, and a
 * released decision the employee acknowledges.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('review_cycles', function (Blueprint $table): void {
            $table->foreignId('annual_plan_id')->nullable()->change();
            $table->smallInteger('year')->nullable();
        });

        Schema::table('appraisals', function (Blueprint $table): void {
            $table->foreignId('peer_id')->nullable();
            $table->string('phase', 24)->default('Self');
            $table->date('deadline')->nullable();
            $table->json('labels')->nullable();
            $table->foreignId('opened_by')->nullable();
            $table->timestampTz('acknowledged_at')->nullable();

            $table->index(['organization_id', 'peer_id']);
            $table->foreign(['organization_id', 'peer_id'], 'appraisals_peer_fk')->references(['organization_id', 'id'])->on('employees')->restrictOnDelete();
        });

        Schema::table('employee_goals', function (Blueprint $table): void {
            $table->foreignId('indicator_id')->nullable()->change();
            $table->decimal('target', 20, 6)->nullable()->change();
            $table->text('result')->nullable();
            $table->smallInteger('position')->default(0);
        });

        // goal_evidence.file_id feeds the media_usage view on PostgreSQL, which
        // forbids a column type rewrite, so only the NOT NULL is dropped there.
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE goal_evidence ALTER COLUMN file_id DROP NOT NULL');
        } else {
            // SQLite rebuilds the table on change(); views reading it must be
            // dropped first and recreated afterwards.
            $views = DB::select("SELECT name, sql FROM sqlite_master WHERE type = 'view'");
            foreach ($views as $view) {
                DB::statement('DROP VIEW IF EXISTS "'.$view->name.'"');
            }
            Schema::table('goal_evidence', function (Blueprint $table): void {
                $table->foreignId('file_id')->nullable()->change();
            });
            foreach ($views as $view) {
                DB::statement($view->sql);
            }
        }

        Schema::table('goal_evidence', function (Blueprint $table): void {
            $table->string('reference', 400)->nullable();
            $table->boolean('shared')->default(true);
            $table->string('attachment_path', 255)->nullable();
            $table->string('attachment_name', 200)->nullable();
        });

        Schema::table('evaluations', function (Blueprint $table): void {
            $table->foreignId('recorded_by')->nullable();
            $table->index(['organization_id', 'recorded_by']);
        });

        Schema::table('review_decisions', function (Blueprint $table): void {
            $table->smallInteger('level')->nullable();
            $table->decimal('leave_days', 6, 1)->nullable();
            $table->string('reference', 400)->nullable();
            $table->text('message')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('review_decisions', function (Blueprint $table): void {
            $table->dropColumn(['level', 'leave_days', 'reference', 'message']);
        });
        Schema::table('evaluations', function (Blueprint $table): void {
            $table->dropIndex(['organization_id', 'recorded_by']);
            $table->dropColumn('recorded_by');
        });
        Schema::table('goal_evidence', function (Blueprint $table): void {
            $table->dropColumn(['reference', 'shared', 'attachment_path', 'attachment_name']);
        });
        Schema::table('employee_goals', function (Blueprint $table): void {
            $table->dropColumn(['result', 'position']);
        });
        Schema::table('appraisals', function (Blueprint $table): void {
            $table->dropForeign('appraisals_peer_fk');
            $table->dropIndex(['organization_id', 'peer_id']);
            $table->dropColumn(['peer_id', 'phase', 'deadline', 'labels', 'opened_by', 'acknowledged_at']);
        });
        Schema::table('review_cycles', function (Blueprint $table): void {
            $table->dropColumn('year');
        });
    }
};
