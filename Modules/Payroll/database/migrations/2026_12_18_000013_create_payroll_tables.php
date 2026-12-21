<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pay_components', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('code', 40);
            $table->string('label', 140);
            $table->string('category', 32);
            $table->string('payer', 24);
            $table->boolean('taxable');
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'code']);
        });

        Schema::create('pay_rules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('component_id');
            $table->string('jurisdiction', 32);
            $table->date('starts');
            $table->date('ends')->nullable();
            $table->jsonb('expression');
            $table->foreignId('approved_by');
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'component_id']);
            $table->index(['organization_id', 'approved_by']);
            $table->foreign(['organization_id', 'component_id'])->references(['organization_id', 'id'])->on('pay_components')->restrictOnDelete();
            $table->foreign(['organization_id', 'approved_by'])->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });

        Schema::create('employee_benefits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('employee_id');
            $table->foreignId('component_id');
            $table->decimal('amount', 20, 4);
            $table->char('currency', 3);
            $table->date('starts');
            $table->date('ends')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'employee_id']);
            $table->index(['organization_id', 'component_id']);
            $table->foreign(['organization_id', 'employee_id'])->references(['organization_id', 'id'])->on('employees')->restrictOnDelete();
            $table->foreign(['organization_id', 'component_id'])->references(['organization_id', 'id'])->on('pay_components')->restrictOnDelete();
        });

        Schema::create('pay_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->date('starts');
            $table->date('ends');
            $table->char('currency', 3);
            $table->string('status', 24);
            $table->foreignId('prepared_by');
            $table->foreignId('approval_id');
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'starts', 'ends', 'currency']);
            $table->index(['organization_id', 'prepared_by']);
            $table->index(['organization_id', 'approval_id']);
            $table->foreign(['organization_id', 'prepared_by'])->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
            $table->foreign(['organization_id', 'approval_id'])->references(['organization_id', 'id'])->on('approval_requests')->restrictOnDelete();
        });

        Schema::create('payslips', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('run_id');
            $table->foreignId('contract_id');
            $table->decimal('gross', 20, 4);
            $table->decimal('deductions', 20, 4);
            $table->decimal('net', 20, 4);
            $table->foreignId('pdf_id')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'run_id', 'contract_id']);
            $table->index(['organization_id', 'contract_id']);
            $table->index(['organization_id', 'pdf_id']);
            $table->foreign(['organization_id', 'run_id'])->references(['organization_id', 'id'])->on('pay_runs')->restrictOnDelete();
            $table->foreign(['organization_id', 'contract_id'])->references(['organization_id', 'id'])->on('employment_contracts')->restrictOnDelete();
            $table->foreign(['organization_id', 'pdf_id'])->references(['organization_id', 'id'])->on('assets')->restrictOnDelete();
        });

        Schema::create('payslip_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('payslip_id');
            $table->foreignId('component_id');
            $table->foreignId('rule_id')->nullable();
            $table->decimal('amount', 20, 4);
            $table->decimal('base', 20, 4)->nullable();
            $table->decimal('rate', 20, 6)->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'payslip_id']);
            $table->index(['organization_id', 'component_id']);
            $table->index(['organization_id', 'rule_id']);
            $table->foreign(['organization_id', 'payslip_id'])->references(['organization_id', 'id'])->on('payslips')->restrictOnDelete();
            $table->foreign(['organization_id', 'component_id'])->references(['organization_id', 'id'])->on('pay_components')->restrictOnDelete();
            $table->foreign(['organization_id', 'rule_id'])->references(['organization_id', 'id'])->on('pay_rules')->restrictOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE pay_rules ADD CONSTRAINT pay_rules_dates_check CHECK (ends IS NULL OR ends >= starts)');
            DB::statement('ALTER TABLE employee_benefits ADD CONSTRAINT employee_benefits_dates_check CHECK (ends IS NULL OR ends >= starts)');
            DB::statement('ALTER TABLE pay_runs ADD CONSTRAINT pay_runs_dates_check CHECK (ends >= starts)');
            DB::statement('ALTER TABLE payslips ADD CONSTRAINT payslips_net_check CHECK (net = gross - deductions)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payslip_lines');
        Schema::dropIfExists('payslips');
        Schema::dropIfExists('pay_runs');
        Schema::dropIfExists('employee_benefits');
        Schema::dropIfExists('pay_rules');
        Schema::dropIfExists('pay_components');
    }
};
