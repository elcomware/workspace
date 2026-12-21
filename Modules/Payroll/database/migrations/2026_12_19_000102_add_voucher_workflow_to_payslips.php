<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // SQLite rebuilds the table when foreign keys are added; views reading it
        // (media_usage) must be dropped first and recreated afterwards.
        $views = DB::getDriverName() === 'sqlite'
            ? DB::select("SELECT name, sql FROM sqlite_master WHERE type = 'view'")
            : [];
        foreach ($views as $view) {
            DB::statement('DROP VIEW IF EXISTS "'.$view->name.'"');
        }

        Schema::table('payslips', function (Blueprint $table): void {
            // Each payslip is a payroll voucher: prepared by HR, decided by Finance, then paid.
            $table->string('status', 24)->default('draft');
            $table->decimal('bonus', 20, 4)->default(0);
            $table->decimal('employer_cost', 20, 4)->default(0);
            $table->text('notes')->nullable();
            $table->text('comment')->nullable();
            $table->foreignId('prepared_by')->nullable();
            $table->foreignId('decided_by')->nullable();
            $table->date('approved_on')->nullable();
            $table->date('paid_on')->nullable();
            $table->string('payment_reference', 90)->nullable();
            $table->jsonb('trail')->nullable();

            $table->index(['organization_id', 'status']);
            $table->foreign(['organization_id', 'prepared_by'])->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
            $table->foreign(['organization_id', 'decided_by'])->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });

        foreach ($views as $view) {
            DB::statement($view->sql);
        }
    }

    public function down(): void
    {
        Schema::table('payslips', function (Blueprint $table): void {
            $table->dropForeign(['organization_id', 'prepared_by']);
            $table->dropForeign(['organization_id', 'decided_by']);
            $table->dropIndex(['organization_id', 'status']);
            $table->dropColumn(['status', 'bonus', 'employer_cost', 'notes', 'comment', 'prepared_by', 'decided_by', 'approved_on', 'paid_on', 'payment_reference', 'trail']);
        });
    }
};
