<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_dispute_cases', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->uuid('request_id');
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('order_line_id');
            $table->unsignedBigInteger('invoice_id');
            $table->unsignedBigInteger('account_id');
            $table->unsignedBigInteger('seller_id');
            $table->char('currency', 3);
            $table->unsignedSmallInteger('minor_units');
            $table->decimal('order_total', 20, 4);
            $table->char('source_binding', 64);
            $table->string('observed_billing_state', 20);
            $table->decimal('observed_verified_received', 20, 4)->nullable();
            $table->string('reason_code', 30);
            $table->foreignId('requester_id');
            $table->unsignedBigInteger('requester_user_id');
            $table->foreignId('reviewer_id');
            $table->unsignedBigInteger('reviewer_user_id');
            $table->foreignId('approval_id');
            $table->char('binding', 64);
            $table->timestampTz('requested_at');
            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'request_id']);
            $table->unique(['organization_id', 'approval_id']);
            $table->index(['organization_id', 'order_id', 'order_line_id'], 'odc_order_line_idx');
            $table->index(['organization_id', 'order_id', 'invoice_id'], 'odc_link_idx');
            $table->foreign(['organization_id', 'order_id', 'invoice_id'], 'odc_link_fk')->references(['organization_id', 'order_id', 'invoice_id'])->on('order_invoice_bindings')->restrictOnDelete();
            foreach (['account_id' => 'accounts', 'requester_id' => 'memberships', 'reviewer_id' => 'memberships', 'approval_id' => 'approval_requests'] as $column => $target) {
                $table->index(['organization_id', $column], 'odc_'.$column.'_idx');
                $table->foreign(['organization_id', $column], 'odc_'.$column.'_fk')->references(['organization_id', 'id'])->on($target)->restrictOnDelete();
            }
        });
        Schema::create('order_dispute_holds', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('case_id');
            $table->timestampTz('opened_at');
            $table->unique(['organization_id', 'case_id']);
            $table->foreign(['organization_id', 'case_id'], 'odh_case_fk')->references(['organization_id', 'id'])->on('order_dispute_cases')->restrictOnDelete();
        });
        Schema::create('order_dispute_decisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('case_id');
            $table->foreignId('reviewer_id');
            $table->unsignedBigInteger('reviewer_user_id');
            $table->string('outcome', 20);
            $table->timestampTz('decided_at');
            $table->unique(['organization_id', 'case_id']);
            $table->index(['organization_id', 'reviewer_id']);
            $table->foreign(['organization_id', 'case_id'], 'odd_hold_fk')->references(['organization_id', 'case_id'])->on('order_dispute_holds')->restrictOnDelete();
            $table->foreign(['organization_id', 'reviewer_id'], 'odd_reviewer_fk')->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE order_dispute_cases ADD CONSTRAINT odc_observation_check CHECK (minor_units BETWEEN 0 AND 4 AND order_total > 0 AND requester_id <> reviewer_id AND requester_user_id <> reviewer_user_id AND observed_billing_state IN ('collectible','settled','unavailable') AND ((observed_billing_state = 'unavailable') = (observed_verified_received IS NULL)) AND (observed_verified_received IS NULL OR (observed_verified_received >= 0 AND observed_verified_received <= order_total)) AND reason_code IN ('source_discrepancy','possible_duplicate','contested_payment','other'))");
            DB::statement("ALTER TABLE order_dispute_decisions ADD CONSTRAINT odd_outcome_check CHECK (outcome IN ('continue_hold','dismiss'))");
        }
    }

    public function down(): void
    {
        foreach (['order_dispute_cases', 'order_dispute_holds', 'order_dispute_decisions'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException('Retained dispute review and hold history prevents schema rollback.');
            }
        }
        Schema::dropIfExists('order_dispute_decisions');
        Schema::dropIfExists('order_dispute_holds');
        Schema::dropIfExists('order_dispute_cases');
    }
};
