<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Existing receipt id is globally unique; add a tenant-safe FK target without rewriting history.
        Schema::table('verified_receipts', fn (Blueprint $table) => $table->unique(['organization_id', 'id'], 'vr_refund_scope_key'));
        Schema::create('order_refund_reservations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->uuid('request_id');
            $table->foreignId('case_id');
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('order_line_id');
            $table->foreignId('invoice_id');
            $table->foreignId('receipt_id');
            $table->foreignId('account_id');
            $table->foreignId('seller_id');
            $table->char('currency', 3);
            $table->unsignedSmallInteger('minor_units');
            $table->decimal('source_amount', 20, 4);
            $table->decimal('amount', 20, 4);
            $table->decimal('quoted_unreserved', 20, 4);
            $table->char('source_digest', 64);
            $table->char('case_binding', 64);
            $table->foreignId('requester_id');
            $table->unsignedBigInteger('requester_user_id');
            $table->foreignId('reviewer_id');
            $table->unsignedBigInteger('reviewer_user_id');
            $table->foreignId('approval_id');
            $table->char('binding', 64);
            $table->timestampTz('requested_at');
            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'request_id'], 'orrv_request_key');
            $table->unique(['organization_id', 'approval_id'], 'orrv_approval_key');
            $table->index(['organization_id', 'order_id', 'invoice_id'], 'orrv_invoice_idx');
            $table->foreign(['organization_id', 'order_id', 'invoice_id'], 'orrv_invoice_fk')->references(['organization_id', 'order_id', 'invoice_id'])->on('order_invoice_bindings')->restrictOnDelete();
            foreach (['receipt_id' => 'verified_receipts', 'case_id' => 'order_dispute_cases', 'account_id' => 'accounts', 'seller_id' => 'legal_entities', 'requester_id' => 'memberships', 'reviewer_id' => 'memberships', 'approval_id' => 'approval_requests'] as $column => $target) {
                $table->index(['organization_id', $column], 'orrv_'.$column.'_idx');
                $table->foreign(['organization_id', $column], 'orrv_'.$column.'_fk')->references(['organization_id', 'id'])->on($target)->restrictOnDelete();
            }
            $table->foreign(['organization_id', 'case_id'], 'orrv_hold_fk')->references(['organization_id', 'case_id'])->on('order_dispute_holds')->restrictOnDelete();
        });
        Schema::create('order_refund_reservation_decisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('reservation_id');
            $table->foreignId('reviewer_id');
            $table->unsignedBigInteger('reviewer_user_id');
            $table->string('outcome', 16);
            $table->timestampTz('decided_at');
            $table->unique(['organization_id', 'reservation_id'], 'orrd_reservation_key');
            $table->index(['organization_id', 'reviewer_id'], 'orrd_reviewer_idx');
            $table->foreign(['organization_id', 'reservation_id'], 'orrd_reservation_fk')->references(['organization_id', 'id'])->on('order_refund_reservations')->restrictOnDelete();
            $table->foreign(['organization_id', 'reviewer_id'], 'orrd_reviewer_fk')->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE order_refund_reservations ADD CONSTRAINT orrv_amount_check CHECK (source_amount > 0 AND amount > 0 AND amount <= quoted_unreserved AND quoted_unreserved <= source_amount AND minor_units BETWEEN 0 AND 4 AND requester_id <> reviewer_id AND requester_user_id <> reviewer_user_id)');
            DB::statement("ALTER TABLE order_refund_reservation_decisions ADD CONSTRAINT orrd_outcome_check CHECK (outcome IN ('approved','declined'))");
        }
    }

    public function down(): void
    {
        if (DB::table('order_refund_reservations')->exists() || DB::table('order_refund_reservation_decisions')->exists()) {
            throw new RuntimeException('Reviewed refund reservation history must be retained.');
        }
        Schema::dropIfExists('order_refund_reservation_decisions');
        Schema::dropIfExists('order_refund_reservations');
        Schema::table('verified_receipts', fn (Blueprint $table) => $table->dropUnique('vr_refund_scope_key'));
    }
};
