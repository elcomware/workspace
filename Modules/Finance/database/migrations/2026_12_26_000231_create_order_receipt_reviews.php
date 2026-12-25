<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_receipt_reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('order_id');
            $table->foreignId('invoice_id');
            $table->foreignId('bank_id');
            $table->foreignId('bank_transaction_id');
            $table->foreignId('bank_match_id');
            $table->foreignId('journal_entry_id');
            $table->foreignId('account_id');
            $table->decimal('amount', 20, 4);
            $table->char('currency', 3);
            $table->text('payer');
            $table->text('evidence');
            $table->char('source_binding', 64);
            $table->char('binding', 64)->nullable();
            $table->foreignId('requester_id');
            $table->foreignId('reviewer_id');
            $table->foreignId('approval_id')->nullable();
            $table->string('status', 16);
            $table->timestampTz('requested_at');
            $table->timestampTz('decided_at')->nullable();
            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'bank_transaction_id'], 'orr_source_unique');
            $table->unique(['organization_id', 'approval_id'], 'orr_approval_unique');
            $table->index(['organization_id', 'order_id', 'invoice_id'], 'orr_exact_link_idx');
            $table->index(['organization_id', 'order_id', 'status'], 'orr_status_idx');
            $table->foreign(['organization_id', 'order_id', 'invoice_id'], 'orr_exact_link_fk')->references(['organization_id', 'order_id', 'invoice_id'])->on('order_invoice_bindings')->restrictOnDelete();
            foreach (['bank_id' => 'bank_accounts', 'bank_transaction_id' => 'bank_transactions', 'bank_match_id' => 'bank_transaction_matches', 'journal_entry_id' => 'journal_entries', 'account_id' => 'accounts', 'requester_id' => 'memberships', 'reviewer_id' => 'memberships', 'approval_id' => 'approval_requests'] as $column => $target) {
                $table->index(['organization_id', $column], 'orr_'.$column.'_idx');
                $table->foreign(['organization_id', $column], 'orr_'.$column.'_fk')->references(['organization_id', 'id'])->on($target)->restrictOnDelete();
            }
        });
        DB::statement("CREATE UNIQUE INDEX orr_pending_order_unique ON order_receipt_reviews (organization_id, order_id) WHERE status = 'pending'");
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE order_receipt_reviews ADD CONSTRAINT orr_status_check CHECK (status IN ('pending', 'approved', 'rejected'))");
            DB::statement('ALTER TABLE order_receipt_reviews ADD CONSTRAINT orr_amount_check CHECK (amount > 0 AND requester_id <> reviewer_id)');
        }
    }

    public function down(): void
    {
        if (DB::table('order_receipt_reviews')->exists()) {
            throw new RuntimeException('Order receipt review history must be retained.');
        }
        Schema::dropIfExists('order_receipt_reviews');
    }
};
