<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fiscal_periods', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->date('starts');
            $table->date('ends');
            $table->string('status', 24);
            $table->foreignId('closed_by')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'starts', 'ends']);
            $table->index(['organization_id', 'closed_by']);
            $table->foreign(['organization_id', 'closed_by'])->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });

        Schema::create('ledger_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('parent_id')->nullable();
            $table->string('code', 32);
            $table->string('name', 160);
            $table->string('category', 32);
            $table->string('normal_side', 8);
            $table->boolean('active');
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'code']);
            $table->index(['organization_id', 'parent_id']);
            $table->foreign(['organization_id', 'parent_id'])->references(['organization_id', 'id'])->on('ledger_accounts')->restrictOnDelete();
        });

        Schema::create('journal_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('period_id');
            $table->string('reference', 48);
            $table->date('transaction_date');
            $table->string('description', 500);
            $table->char('currency', 3);
            $table->string('status', 24);
            $table->foreignId('posted_by')->nullable();
            $table->timestampTz('posted_at')->nullable();
            $table->foreignId('reversal_of_id')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'reference']);
            $table->index(['organization_id', 'period_id']);
            $table->index(['organization_id', 'posted_by']);
            $table->index(['organization_id', 'reversal_of_id']);
            $table->foreign(['organization_id', 'period_id'])->references(['organization_id', 'id'])->on('fiscal_periods')->restrictOnDelete();
            $table->foreign(['organization_id', 'posted_by'])->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
            $table->foreign(['organization_id', 'reversal_of_id'])->references(['organization_id', 'id'])->on('journal_entries')->restrictOnDelete();
        });

        Schema::create('journal_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('entry_id');
            $table->foreignId('ledger_account_id');
            $table->foreignId('project_id')->nullable();
            $table->foreignId('unit_id')->nullable();
            $table->decimal('debit', 20, 4);
            $table->decimal('credit', 20, 4);
            $table->string('memo', 300)->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'entry_id']);
            $table->index(['organization_id', 'ledger_account_id']);
            $table->index(['organization_id', 'project_id']);
            $table->index(['organization_id', 'unit_id']);
            $table->foreign(['organization_id', 'entry_id'])->references(['organization_id', 'id'])->on('journal_entries')->restrictOnDelete();
            $table->foreign(['organization_id', 'ledger_account_id'])->references(['organization_id', 'id'])->on('ledger_accounts')->restrictOnDelete();
            $table->foreign(['organization_id', 'project_id'])->references(['organization_id', 'id'])->on('projects')->restrictOnDelete();
            $table->foreign(['organization_id', 'unit_id'])->references(['organization_id', 'id'])->on('units')->restrictOnDelete();
        });

        Schema::create('invoices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('account_id');
            $table->foreignId('project_id')->nullable();
            $table->string('reference', 60);
            $table->date('issued_on');
            $table->date('due_on');
            $table->char('currency', 3);
            $table->string('status', 24);
            $table->foreignId('entry_id')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'reference']);
            $table->index(['organization_id', 'account_id']);
            $table->index(['organization_id', 'project_id']);
            $table->index(['organization_id', 'entry_id']);
            $table->foreign(['organization_id', 'account_id'])->references(['organization_id', 'id'])->on('accounts')->restrictOnDelete();
            $table->foreign(['organization_id', 'project_id'], 'invoices_project_fk')->references(['organization_id', 'id'])->on('projects')->restrictOnDelete();
            $table->foreign(['organization_id', 'account_id', 'project_id'], 'invoices_account_project_fk')->references(['organization_id', 'account_id', 'id'])->on('projects')->restrictOnDelete();
            $table->foreign(['organization_id', 'entry_id'])->references(['organization_id', 'id'])->on('journal_entries')->restrictOnDelete();
        });

        Schema::create('invoice_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('invoice_id');
            $table->string('description', 300);
            $table->foreignId('offer_id')->nullable();
            $table->decimal('quantity', 20, 6);
            $table->decimal('unit_price', 20, 4);
            $table->decimal('tax_rate', 7, 4);
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'invoice_id']);
            $table->index(['organization_id', 'offer_id']);
            $table->foreign(['organization_id', 'invoice_id'])->references(['organization_id', 'id'])->on('invoices')->restrictOnDelete();
            $table->foreign(['organization_id', 'offer_id'])->references(['organization_id', 'id'])->on('offers')->restrictOnDelete();
        });

        Schema::create('payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('account_id');
            $table->string('reference', 80);
            $table->date('paid_on');
            $table->string('method', 32);
            $table->char('currency', 3);
            $table->decimal('amount', 20, 4);
            $table->foreignId('entry_id')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'reference']);
            $table->index(['organization_id', 'account_id']);
            $table->index(['organization_id', 'entry_id']);
            $table->foreign(['organization_id', 'account_id'])->references(['organization_id', 'id'])->on('accounts')->restrictOnDelete();
            $table->foreign(['organization_id', 'entry_id'])->references(['organization_id', 'id'])->on('journal_entries')->restrictOnDelete();
        });

        Schema::create('allocations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('payment_id');
            $table->foreignId('invoice_id');
            $table->decimal('amount', 20, 4);
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'payment_id', 'invoice_id']);
            $table->index(['organization_id', 'invoice_id']);
            $table->foreign(['organization_id', 'payment_id'])->references(['organization_id', 'id'])->on('payments')->restrictOnDelete();
            $table->foreign(['organization_id', 'invoice_id'])->references(['organization_id', 'id'])->on('invoices')->restrictOnDelete();
        });

        Schema::create('vouchers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('run_id')->nullable();
            $table->string('reference', 60);
            $table->decimal('amount', 20, 4);
            $table->char('currency', 3);
            $table->string('payee', 180);
            $table->foreignId('approval_id');
            $table->foreignId('entry_id')->nullable();
            $table->date('paid_on')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'reference']);
            $table->index(['organization_id', 'run_id']);
            $table->index(['organization_id', 'approval_id']);
            $table->index(['organization_id', 'entry_id']);
            $table->foreign(['organization_id', 'run_id'])->references(['organization_id', 'id'])->on('pay_runs')->restrictOnDelete();
            $table->foreign(['organization_id', 'approval_id'])->references(['organization_id', 'id'])->on('approval_requests')->restrictOnDelete();
            $table->foreign(['organization_id', 'entry_id'])->references(['organization_id', 'id'])->on('journal_entries')->restrictOnDelete();
        });

        Schema::create('fixed_assets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('purchase_line_id')->nullable();
            $table->string('tag', 60);
            $table->string('name', 160);
            $table->decimal('cost', 20, 4);
            $table->char('currency', 3);
            $table->date('acquired_on');
            $table->integer('useful_months');
            $table->foreignId('custodian_id')->nullable();
            $table->foreignId('location_id')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'tag']);
            $table->index(['organization_id', 'purchase_line_id']);
            $table->index(['organization_id', 'custodian_id']);
            $table->index(['organization_id', 'location_id']);
            $table->foreign(['organization_id', 'purchase_line_id'])->references(['organization_id', 'id'])->on('purchase_lines')->restrictOnDelete();
            $table->foreign(['organization_id', 'custodian_id'])->references(['organization_id', 'id'])->on('employees')->restrictOnDelete();
            $table->foreign(['organization_id', 'location_id'])->references(['organization_id', 'id'])->on('locations')->restrictOnDelete();
        });

        Schema::create('depreciation_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('asset_id');
            $table->foreignId('period_id');
            $table->foreignId('entry_id');
            $table->decimal('amount', 20, 4);
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'asset_id', 'period_id']);
            $table->index(['organization_id', 'period_id']);
            $table->index(['organization_id', 'entry_id']);
            $table->foreign(['organization_id', 'asset_id'])->references(['organization_id', 'id'])->on('fixed_assets')->restrictOnDelete();
            $table->foreign(['organization_id', 'period_id'])->references(['organization_id', 'id'])->on('fiscal_periods')->restrictOnDelete();
            $table->foreign(['organization_id', 'entry_id'])->references(['organization_id', 'id'])->on('journal_entries')->restrictOnDelete();
        });

        Schema::create('bank_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('ledger_account_id');
            $table->string('name', 140);
            $table->char('currency', 3);
            $table->string('masked_number', 40);
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'ledger_account_id']);
            $table->foreign(['organization_id', 'ledger_account_id'])->references(['organization_id', 'id'])->on('ledger_accounts')->restrictOnDelete();
        });

        Schema::create('bank_transactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('bank_id');
            $table->date('booked_on');
            $table->string('reference', 180);
            $table->decimal('amount', 20, 4);
            $table->foreignId('entry_id')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'bank_id', 'reference']);
            $table->index(['organization_id', 'entry_id']);
            $table->foreign(['organization_id', 'bank_id'])->references(['organization_id', 'id'])->on('bank_accounts')->restrictOnDelete();
            $table->foreign(['organization_id', 'entry_id'])->references(['organization_id', 'id'])->on('journal_entries')->restrictOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE fiscal_periods ADD CONSTRAINT fiscal_periods_dates_check CHECK (ends >= starts)');
            DB::statement('ALTER TABLE ledger_accounts ADD CONSTRAINT ledger_accounts_not_self_check CHECK (parent_id IS NULL OR parent_id <> id)');
            DB::statement("ALTER TABLE ledger_accounts ADD CONSTRAINT ledger_accounts_category_side_check CHECK (category IN ('asset','liability','equity','income','expense') AND normal_side IN ('debit','credit'))");
            DB::statement('ALTER TABLE journal_entries ADD CONSTRAINT journal_entries_not_self_reversal_check CHECK (reversal_of_id IS NULL OR reversal_of_id <> id)');
            DB::statement("ALTER TABLE journal_entries ADD CONSTRAINT journal_entries_status_check CHECK (status IN ('draft','posted','void') AND (status <> 'posted' OR (posted_at IS NOT NULL AND posted_by IS NOT NULL)))");
            DB::statement('CREATE INDEX ledger_by_date ON journal_entries (organization_id, transaction_date) WHERE status = \'posted\'');
            DB::statement('ALTER TABLE journal_lines ADD CONSTRAINT journal_lines_one_side_check CHECK ((debit > 0 AND credit = 0) OR (credit > 0 AND debit = 0))');
            DB::statement('ALTER TABLE invoices ADD CONSTRAINT invoices_dates_check CHECK (due_on >= issued_on)');
            DB::statement('ALTER TABLE invoice_lines ADD CONSTRAINT invoice_lines_quantity_check CHECK (quantity > 0)');
            DB::statement('ALTER TABLE invoice_lines ADD CONSTRAINT invoice_lines_tax_rate_check CHECK (tax_rate BETWEEN 0 AND 100)');
            DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_amount_check CHECK (amount > 0)');
            DB::statement('ALTER TABLE allocations ADD CONSTRAINT allocations_amount_check CHECK (amount > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_transactions');
        Schema::dropIfExists('bank_accounts');
        Schema::dropIfExists('depreciation_entries');
        Schema::dropIfExists('fixed_assets');
        Schema::dropIfExists('vouchers');
        Schema::dropIfExists('allocations');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('invoice_lines');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('journal_lines');
        Schema::dropIfExists('journal_entries');
        Schema::dropIfExists('ledger_accounts');
        Schema::dropIfExists('fiscal_periods');
    }
};
