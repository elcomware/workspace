<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_refund_return_reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->uuid('request_id');
            $table->foreignId('reservation_id');
            $table->foreignId('bank_id');
            $table->foreignId('bank_transaction_id');
            $table->foreignId('bank_match_id');
            $table->foreignId('journal_entry_id');
            $table->foreignId('bank_line_id');
            $table->foreignId('receivable_line_id');
            $table->char('currency', 3);
            $table->decimal('amount', 20, 4);
            $table->char('reservation_binding', 64);
            $table->char('source_binding', 64);
            $table->text('payee');
            $table->text('evidence');
            $table->foreignId('requester_id');
            $table->unsignedBigInteger('requester_user_id');
            $table->foreignId('reviewer_id');
            $table->unsignedBigInteger('reviewer_user_id');
            $table->foreignId('approval_id');
            $table->char('binding', 64);
            $table->timestampTz('requested_at');
            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'request_id'], 'orrt_request_key');
            $table->unique(['organization_id', 'approval_id'], 'orrt_approval_key');
            foreach (['reservation_id' => 'order_refund_reservations', 'bank_id' => 'bank_accounts', 'bank_transaction_id' => 'bank_transactions', 'bank_match_id' => 'bank_transaction_matches', 'journal_entry_id' => 'journal_entries', 'bank_line_id' => 'journal_lines', 'receivable_line_id' => 'journal_lines', 'requester_id' => 'memberships', 'reviewer_id' => 'memberships', 'approval_id' => 'approval_requests'] as $key => $target) {
                $table->index(['organization_id', $key], 'orrt_'.$key.'_idx');
                $table->foreign(['organization_id', $key], 'orrt_'.$key.'_fk')->references(['organization_id', 'id'])->on($target)->restrictOnDelete();
            }
        });
        Schema::create('order_refund_return_decisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('review_id');
            $table->foreignId('reviewer_id');
            $table->unsignedBigInteger('reviewer_user_id');
            $table->string('outcome', 16);
            $table->timestampTz('decided_at');
            $table->unique(['organization_id', 'review_id'], 'orrtd_review_key');
            $table->index(['organization_id', 'reviewer_id'], 'orrtd_reviewer_idx');
            $table->foreign(['organization_id', 'review_id'], 'orrtd_review_fk')->references(['organization_id', 'id'])->on('order_refund_return_reviews')->restrictOnDelete();
            $table->foreign(['organization_id', 'reviewer_id'], 'orrtd_reviewer_fk')->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });
        Schema::create('order_refund_adjustments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('review_id');
            $table->foreignId('reservation_id');
            $table->foreignId('receipt_id');
            $table->unsignedBigInteger('order_id');
            $table->foreignId('invoice_id');
            $table->foreignId('bank_transaction_id');
            $table->foreignId('bank_match_id');
            $table->foreignId('journal_entry_id');
            $table->char('currency', 3);
            $table->decimal('amount', 20, 4);
            $table->char('binding', 64);
            $table->timestampTz('verified_at');
            $table->unique(['organization_id', 'review_id'], 'ora_review_once');
            $table->unique(['organization_id', 'reservation_id'], 'ora_reservation_once');
            $table->unique(['organization_id', 'bank_transaction_id'], 'ora_transaction_once');
            $table->unique(['organization_id', 'bank_match_id'], 'ora_match_once');
            $table->unique(['organization_id', 'journal_entry_id'], 'ora_journal_once');
            $table->index(['organization_id', 'order_id', 'invoice_id'], 'ora_order_idx');
            $table->foreign(['organization_id', 'order_id', 'invoice_id'], 'ora_order_fk')->references(['organization_id', 'order_id', 'invoice_id'])->on('order_invoice_bindings')->restrictOnDelete();
            foreach (['review_id' => 'order_refund_return_reviews', 'reservation_id' => 'order_refund_reservations', 'receipt_id' => 'verified_receipts', 'bank_transaction_id' => 'bank_transactions', 'bank_match_id' => 'bank_transaction_matches', 'journal_entry_id' => 'journal_entries'] as $key => $target) {
                $table->index(['organization_id', $key], 'ora_'.$key.'_idx');
                $table->foreign(['organization_id', $key], 'ora_'.$key.'_fk')->references(['organization_id', 'id'])->on($target)->restrictOnDelete();
            }
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE order_refund_return_reviews ADD CONSTRAINT orrt_independent_check CHECK (amount > 0 AND requester_id <> reviewer_id AND requester_user_id <> reviewer_user_id AND bank_line_id <> receivable_line_id)');
            DB::statement("ALTER TABLE order_refund_return_decisions ADD CONSTRAINT orrtd_outcome_check CHECK (outcome IN ('approved','declined'))");
            DB::statement('ALTER TABLE order_refund_adjustments ADD CONSTRAINT ora_amount_check CHECK (amount > 0)');
        }
    }

    public function down(): void
    {
        if (DB::table('order_refund_return_reviews')->exists() || DB::table('order_refund_return_decisions')->exists() || DB::table('order_refund_adjustments')->exists()) {
            throw new RuntimeException('Verified return review and adjustment history must be retained.');
        }
        Schema::dropIfExists('order_refund_adjustments');
        Schema::dropIfExists('order_refund_return_decisions');
        Schema::dropIfExists('order_refund_return_reviews');
    }
};
