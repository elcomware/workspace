<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('provider_capture_postings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('observation_id');
            $table->foreignId('session_id');
            $table->foreignId('preflight_id');
            $table->unsignedBigInteger('order_id');
            $table->foreignId('invoice_id');
            $table->foreignId('clearing_policy_id');
            $table->foreignId('clearing_approval_id');
            $table->foreignId('receivable_entry_id');
            $table->foreignId('receivable_line_id');
            $table->foreignId('clearing_account_id');
            $table->foreignId('receivable_account_id');
            $table->char('capture_identity_digest', 64)->unique();
            $table->char('binding', 64);
            $table->char('currency', 3);
            $table->decimal('amount', 20, 4);
            $table->date('posting_date');
            $table->timestampTz('posted_at');
            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'observation_id'], 'pcp_observation_once');
            $table->unique(['organization_id', 'session_id'], 'pcp_session_once');
            $table->unique(['organization_id', 'order_id', 'invoice_id'], 'pcp_order_once');
            $table->foreign(['organization_id', 'order_id', 'invoice_id'], 'pcp_order_link_fk')->references(['organization_id', 'order_id', 'invoice_id'])->on('order_invoice_bindings')->restrictOnDelete();
            foreach (['observation_id' => 'hosted_checkout_capture_observations', 'session_id' => 'hosted_checkout_sessions', 'preflight_id' => 'hosted_checkout_dispatch_preflights', 'clearing_policy_id' => 'provider_clearing_policy_versions', 'clearing_approval_id' => 'approval_requests', 'receivable_entry_id' => 'journal_entries', 'receivable_line_id' => 'journal_lines', 'clearing_account_id' => 'ledger_accounts', 'receivable_account_id' => 'ledger_accounts'] as $key => $target) {
                $table->index(['organization_id', $key], 'pcpost_'.$key.'_idx');
                $table->foreign(['organization_id', $key], 'pcpost_'.$key.'_fk')->references(['organization_id', 'id'])->on($target)->restrictOnDelete();
            }
        });
        // SQLite's table-rebuild introspection cannot reconstruct expression/partial indexes.
        // Remove only the existing named reference index during rebuild, then recreate its exact SQL.
        $this->beforeSqlitePaymentRebuild();
        foreach (['journal_entries', 'payments'] as $target) {
            Schema::table($target, function (Blueprint $table) use ($target): void {
                $table->foreignId('provider_capture_posting_id')->nullable();
                $table->unique(['organization_id', 'provider_capture_posting_id'], $target.'_capture_once');
                $table->foreign(['organization_id', 'provider_capture_posting_id'], $target.'_capture_fk')->references(['organization_id', 'id'])->on('provider_capture_postings')->restrictOnDelete();
            });
        }
        $this->afterSqlitePaymentRebuild();
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE provider_capture_postings ADD CONSTRAINT pcpost_exact_check CHECK (amount > 0 AND clearing_account_id <> receivable_account_id AND capture_identity_digest ~ '^[a-f0-9]{64}$' AND binding ~ '^[a-f0-9]{64}$')");
            DB::statement('ALTER TABLE journal_entries DROP CONSTRAINT journal_entries_status_check');
            DB::statement("ALTER TABLE journal_entries ADD CONSTRAINT journal_entries_status_check CHECK (status IN ('draft','posted','void') AND (status <> 'posted' OR (posted_at IS NOT NULL AND ((posted_by IS NOT NULL AND provider_capture_posting_id IS NULL) OR (posted_by IS NULL AND provider_capture_posting_id IS NOT NULL)))) AND (provider_capture_posting_id IS NULL OR (status = 'posted' AND posted_by IS NULL AND reversal_of_id IS NULL)))");
            DB::statement("ALTER TABLE payments ADD CONSTRAINT payment_capture_origin_check CHECK ((method = 'provider_capture' AND provider_capture_posting_id IS NOT NULL AND recorded_by IS NULL AND entry_id IS NOT NULL) OR (method <> 'provider_capture' AND provider_capture_posting_id IS NULL))");
        }
    }

    public function down(): void
    {
        if (DB::table('provider_capture_postings')->exists()) {
            throw new RuntimeException('Verified provider capture posting history must be retained.');
        }
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE payments DROP CONSTRAINT payment_capture_origin_check');
            DB::statement('ALTER TABLE journal_entries DROP CONSTRAINT journal_entries_status_check');
            DB::statement("ALTER TABLE journal_entries ADD CONSTRAINT journal_entries_status_check CHECK (status IN ('draft','posted','void') AND (status <> 'posted' OR (posted_at IS NOT NULL AND posted_by IS NOT NULL)))");
        }
        $this->beforeSqlitePaymentRebuild();
        foreach (['journal_entries', 'payments'] as $target) {
            Schema::table($target, function (Blueprint $table) use ($target): void {
                $table->dropForeign($target.'_capture_fk');
                $table->dropUnique($target.'_capture_once');
                $table->dropColumn('provider_capture_posting_id');
            });
        }
        $this->afterSqlitePaymentRebuild();
        Schema::dropIfExists('provider_capture_postings');
    }

    private function beforeSqlitePaymentRebuild(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('DROP INDEX payments_external_reference_unique');
        }
    }

    private function afterSqlitePaymentRebuild(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::statement("CREATE UNIQUE INDEX payments_external_reference_unique ON payments (organization_id, lower(trim(external_reference))) WHERE external_reference IS NOT NULL AND trim(external_reference) <> ''");
        }
    }
};
