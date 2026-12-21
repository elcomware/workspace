<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Every book record belongs to one legal entity. Existing rows go to the organisation's primary
 * entity. Ledger accounts also learn the role, class and section of a jurisdiction pack, and
 * journal entries carry the journal they are kept in (VT, AC, BQ, CA or OD).
 */
return new class extends Migration
{
    /** @var list<string> */
    private const array TABLES = ['fiscal_periods', 'ledger_accounts', 'journal_entries', 'invoices', 'bank_accounts', 'fixed_assets'];

    /** Codes of the earlier generic chart and the role each one played (used once, to convert old books). */
    private const array LEGACY_ROLES = [
        '1000' => 'cash', '1200' => 'receivable', '1300' => 'stock', '1500' => 'equipment', '1590' => 'depreciation',
        '2000' => 'vendor', '2010' => 'equipmentVendor', '2100' => 'wages', '2150' => 'provisions', '2200' => 'shortLoan',
        '2500' => 'longLoan', '3000' => 'capital', '3100' => 'drawings', '4000' => 'sales', '5000' => 'direct',
        '6000' => 'payroll', '6100' => 'overhead', '6700' => 'wear', '6800' => 'interest', '6900' => 'tax',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->foreignId('legal_entity_id')->nullable();
            });
            DB::statement("UPDATE {$name} SET legal_entity_id = (SELECT e.id FROM legal_entities e WHERE e.organization_id = {$name}.organization_id AND e.is_primary = true LIMIT 1)");
        }

        // An organisation with books but no primary entity cannot be converted safely.
        foreach (self::TABLES as $name) {
            if (DB::table($name)->whereNull('legal_entity_id')->exists()) {
                throw new RuntimeException("Some {$name} rows belong to an organisation with no primary legal entity. Create the entity first.");
            }
        }

        foreach (self::TABLES as $name) {
            if (DB::getDriverName() === 'pgsql') {
                DB::statement("ALTER TABLE {$name} ALTER COLUMN legal_entity_id SET NOT NULL");
            } else {
                Schema::table($name, fn (Blueprint $table) => $table->unsignedBigInteger('legal_entity_id')->nullable(false)->change());
            }
            Schema::table($name, function (Blueprint $table) use ($name): void {
                $table->foreign(['organization_id', 'legal_entity_id'], $name.'_entity_fk')->references(['organization_id', 'id'])->on('legal_entities')->restrictOnDelete();
            });
        }

        Schema::table('ledger_accounts', function (Blueprint $table): void {
            $table->string('role', 48)->nullable();
            $table->string('pack_code', 32)->nullable();
            $table->smallInteger('class')->nullable();
            $table->boolean('postable')->default(true);
            $table->string('section', 32)->nullable();
            $table->string('display_name', 200)->nullable();
        });
        foreach (self::LEGACY_ROLES as $code => $role) {
            DB::table('ledger_accounts')->where('code', $code)->whereNull('role')->update(['role' => $role]);
        }
        Schema::table('ledger_accounts', function (Blueprint $table): void {
            $table->dropUnique(['organization_id', 'code']);
            $table->unique(['organization_id', 'legal_entity_id', 'code'], 'ledger_accounts_entity_code_unique');
            $table->index(['organization_id', 'legal_entity_id', 'parent_id'], 'ledger_accounts_entity_parent_index');
        });
        DB::statement('CREATE UNIQUE INDEX ledger_accounts_entity_role_unique ON ledger_accounts (organization_id, legal_entity_id, role) WHERE role IS NOT NULL');
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE ledger_accounts ADD CONSTRAINT ledger_accounts_class_check CHECK (class IS NULL OR class BETWEEN 1 AND 9)');
        }

        Schema::table('journal_entries', function (Blueprint $table): void {
            $table->string('journal_code', 16)->default('OD');
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE journal_entries ADD CONSTRAINT journal_entries_journal_code_check CHECK (journal_code IN ('VT', 'AC', 'BQ', 'CA', 'OD'))");
        }
        $this->backfillJournalCodes();

        Schema::table('fiscal_periods', function (Blueprint $table): void {
            $table->dropUnique(['organization_id', 'starts', 'ends']);
            $table->unique(['organization_id', 'legal_entity_id', 'starts', 'ends'], 'fiscal_periods_entity_range_unique');
        });
        Schema::table('journal_entries', function (Blueprint $table): void {
            $table->index(['organization_id', 'legal_entity_id', 'status', 'transaction_date'], 'journal_entries_entity_list_index');
            $table->index(['organization_id', 'legal_entity_id', 'journal_code'], 'journal_entries_entity_journal_index');
        });
        Schema::table('invoices', function (Blueprint $table): void {
            $table->index(['organization_id', 'legal_entity_id', 'status', 'due_on'], 'invoices_entity_status_due_index');
        });
        Schema::table('bank_accounts', function (Blueprint $table): void {
            $table->index(['organization_id', 'legal_entity_id'], 'bank_accounts_entity_index');
        });
        Schema::table('fixed_assets', function (Blueprint $table): void {
            $table->index(['organization_id', 'legal_entity_id', 'acquired_on'], 'fixed_assets_entity_index');
        });
    }

    public function down(): void
    {
        Schema::table('fixed_assets', fn (Blueprint $table) => $table->dropIndex('fixed_assets_entity_index'));
        Schema::table('bank_accounts', fn (Blueprint $table) => $table->dropIndex('bank_accounts_entity_index'));
        Schema::table('invoices', fn (Blueprint $table) => $table->dropIndex('invoices_entity_status_due_index'));
        Schema::table('journal_entries', function (Blueprint $table): void {
            $table->dropIndex('journal_entries_entity_list_index');
            $table->dropIndex('journal_entries_entity_journal_index');
        });
        Schema::table('fiscal_periods', function (Blueprint $table): void {
            $table->dropUnique('fiscal_periods_entity_range_unique');
            $table->unique(['organization_id', 'starts', 'ends']);
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE journal_entries DROP CONSTRAINT journal_entries_journal_code_check');
            DB::statement('ALTER TABLE ledger_accounts DROP CONSTRAINT ledger_accounts_class_check');
        }
        Schema::table('journal_entries', fn (Blueprint $table) => $table->dropColumn('journal_code'));
        DB::statement('DROP INDEX ledger_accounts_entity_role_unique');
        Schema::table('ledger_accounts', function (Blueprint $table): void {
            $table->dropIndex('ledger_accounts_entity_parent_index');
            $table->dropUnique('ledger_accounts_entity_code_unique');
            $table->unique(['organization_id', 'code']);
            $table->dropColumn(['role', 'pack_code', 'class', 'postable', 'section', 'display_name']);
        });
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) use ($name): void {
                $table->dropForeign($name.'_entity_fk');
                $table->dropColumn('legal_entity_id');
            });
        }
    }

    /** Entries that were typed or issued before journals existed get the journal they belong in. */
    private function backfillJournalCodes(): void
    {
        $touches = static fn (string $roles): string => "EXISTS (SELECT 1 FROM journal_lines l JOIN ledger_accounts a ON a.organization_id = l.organization_id AND a.id = l.ledger_account_id WHERE l.organization_id = journal_entries.organization_id AND l.entry_id = journal_entries.id AND a.role IN ({$roles}) %s)";

        DB::statement('UPDATE journal_entries SET journal_code = \'OD\'');
        DB::statement('UPDATE journal_entries SET journal_code = \'BQ\' WHERE '.sprintf($touches("'cash'"), ''));
        DB::statement('UPDATE journal_entries SET journal_code = \'CA\' WHERE journal_code = \'OD\' AND '.sprintf($touches("'petty_cash'"), ''));
        DB::statement('UPDATE journal_entries SET journal_code = \'AC\' WHERE '.sprintf($touches("'vendor', 'equipmentVendor'"), 'AND l.credit > 0'));
        DB::statement('UPDATE journal_entries SET journal_code = \'VT\' WHERE '.sprintf($touches("'sales'"), 'AND l.credit > 0'));
        DB::statement('UPDATE journal_entries SET journal_code = \'VT\' WHERE EXISTS (SELECT 1 FROM invoices i WHERE i.organization_id = journal_entries.organization_id AND i.entry_id = journal_entries.id)');
        DB::statement('UPDATE journal_entries SET journal_code = \'BQ\' WHERE EXISTS (SELECT 1 FROM payments p WHERE p.organization_id = journal_entries.organization_id AND p.entry_id = journal_entries.id)');
        // An entry that already carries a journal in its number keeps that journal.
        DB::statement("UPDATE journal_entries SET journal_code = substr(reference, 1, 2) WHERE substr(reference, 3, 1) = '-' AND substr(reference, 1, 2) IN ('VT', 'AC', 'BQ', 'CA', 'OD')");
    }
};
