<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_receivable_policies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('legal_entity_id');
            $table->foreignId('activation_id');
            $table->unsignedInteger('version');
            $table->char('currency', 3);
            $table->foreignId('receivable_account_id');
            $table->foreignId('revenue_account_id');
            $table->foreignId('tax_account_id')->nullable();
            $table->foreignId('author_id');
            $table->foreignId('reviewer_id');
            $table->foreignId('approval_id')->nullable();
            $table->char('binding', 64)->nullable();
            $table->string('status', 16);
            $table->timestampTz('decided_at')->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->foreignId('revoked_by')->nullable();
            $table->timestampsTz();
            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'legal_entity_id', 'activation_id', 'version'], 'orp_version_key');
            $table->unique(['organization_id', 'approval_id'], 'orp_approval_key');
            $table->foreign(['organization_id', 'legal_entity_id', 'activation_id'], 'orp_activation_fk')->references(['organization_id', 'legal_entity_id', 'id'])->on('reviewed_invoice_tax_activations')->restrictOnDelete();
            foreach (['legal_entity_id' => 'legal_entities', 'receivable_account_id' => 'ledger_accounts', 'revenue_account_id' => 'ledger_accounts', 'tax_account_id' => 'ledger_accounts', 'author_id' => 'memberships', 'reviewer_id' => 'memberships', 'approval_id' => 'approval_requests', 'revoked_by' => 'memberships'] as $key => $target) {
                $table->index(['organization_id', $key], 'orp_'.$key.'_idx');
                $table->foreign(['organization_id', $key], 'orp_'.$key.'_fk')->references(['organization_id', 'id'])->on($target)->restrictOnDelete();
            }
        });
        DB::statement("CREATE UNIQUE INDEX orp_active_key ON order_receivable_policies (organization_id, legal_entity_id, activation_id) WHERE status IN ('pending','approved')");
        Schema::create('order_receivable_postings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('order_id');
            $table->foreignId('invoice_id');
            $table->foreignId('policy_id');
            $table->foreignId('journal_entry_id');
            $table->foreignId('posted_by');
            $table->char('binding', 64);
            $table->char('currency', 3);
            $table->decimal('net', 20, 4);
            $table->decimal('tax', 20, 4);
            $table->decimal('gross', 20, 4);
            $table->timestampTz('posted_at');
            $table->unique(['organization_id', 'order_id', 'invoice_id'], 'orj_link_key');
            $table->unique(['organization_id', 'invoice_id'], 'orj_invoice_key');
            $table->unique(['organization_id', 'journal_entry_id'], 'orj_journal_key');
            $table->foreign(['organization_id', 'order_id', 'invoice_id'], 'orj_link_fk')->references(['organization_id', 'order_id', 'invoice_id'])->on('order_invoice_bindings')->restrictOnDelete();
            foreach (['policy_id' => 'order_receivable_policies', 'journal_entry_id' => 'journal_entries', 'posted_by' => 'memberships'] as $key => $target) {
                $table->index(['organization_id', $key], 'orj_'.$key.'_idx');
                $table->foreign(['organization_id', $key], 'orj_'.$key.'_fk')->references(['organization_id', 'id'])->on($target)->restrictOnDelete();
            }
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE order_receivable_policies ADD CONSTRAINT orp_state_check CHECK (status IN ('pending','approved','rejected','revoked') AND author_id <> reviewer_id AND receivable_account_id <> revenue_account_id AND (tax_account_id IS NULL OR tax_account_id NOT IN (receivable_account_id,revenue_account_id)))");
            DB::statement('ALTER TABLE order_receivable_postings ADD CONSTRAINT orj_exact_amount CHECK (net > 0 AND tax >= 0 AND gross = net + tax)');
        }
    }

    public function down(): void
    {
        if (DB::table('order_receivable_postings')->exists() || DB::table('order_receivable_policies')->exists()) {
            throw new RuntimeException('Reviewed receivable accounting history must be retained.');
        }
        Schema::dropIfExists('order_receivable_postings');
        Schema::dropIfExists('order_receivable_policies');
    }
};
