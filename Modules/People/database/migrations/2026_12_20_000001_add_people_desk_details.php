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
        Schema::table('vacancies', function (Blueprint $table): void {
            $table->foreignId('location_id')->nullable();
            $table->index(['organization_id', 'location_id']);
            $table->foreign(['organization_id', 'location_id'])->references(['organization_id', 'id'])->on('locations')->restrictOnDelete();
        });

        Schema::table('applications', function (Blueprint $table): void {
            $table->string('source', 120)->nullable();
            $table->string('portfolio', 500)->nullable();
            $table->text('decision_note')->nullable();
            $table->text('message')->nullable();
        });

        Schema::table('job_offers', function (Blueprint $table): void {
            $table->decimal('base_pay', 20, 4)->nullable();
            $table->date('starts_on')->nullable();
            $table->text('terms')->nullable();
        });

        Schema::table('onboarding_tasks', function (Blueprint $table): void {
            $table->string('status', 24)->default('To do');
            $table->text('note')->nullable();
            $table->foreignId('completed_by_id')->nullable();
            $table->foreign(['organization_id', 'completed_by_id'])->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });

        Schema::table('leave_requests', function (Blueprint $table): void {
            $table->text('reason')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('leave_requests', fn (Blueprint $table) => $table->dropColumn('reason'));
        Schema::table('onboarding_tasks', function (Blueprint $table): void {
            $table->dropForeign(['organization_id', 'completed_by_id']);
            $table->dropColumn(['status', 'note', 'completed_by_id']);
        });
        Schema::table('job_offers', fn (Blueprint $table) => $table->dropColumn(['base_pay', 'starts_on', 'terms']));
        Schema::table('applications', fn (Blueprint $table) => $table->dropColumn(['source', 'portfolio', 'decision_note', 'message']));
        Schema::table('vacancies', function (Blueprint $table): void {
            $table->dropForeign(['organization_id', 'location_id']);
            $table->dropIndex(['organization_id', 'location_id']);
            $table->dropColumn('location_id');
        });
    }
};
