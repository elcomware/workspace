<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_dispute_release_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->uuid('request_id');
            $table->foreignId('case_id');
            $table->unsignedBigInteger('continued_decision_id');
            $table->char('case_binding', 64);
            $table->string('observed_billing_state', 20);
            $table->decimal('observed_verified_received', 20, 4);
            $table->decimal('observed_remaining', 20, 4);
            $table->string('reason_code', 32);
            $table->foreignId('requester_id');
            $table->unsignedBigInteger('requester_user_id');
            $table->foreignId('reviewer_id');
            $table->unsignedBigInteger('reviewer_user_id');
            $table->foreignId('approval_id');
            $table->char('binding', 64);
            $table->timestampTz('requested_at');
            $table->timestampTz('expires_at');
            $table->unique(['organization_id', 'id', 'case_id'], 'odrr_identity_unique');
            $table->unique(['organization_id', 'request_id'], 'odrr_request_unique');
            $table->unique(['organization_id', 'approval_id'], 'odrr_approval_unique');
            $table->index(['organization_id', 'case_id', 'expires_at'], 'odrr_case_expiry_idx');
            $table->foreign(['organization_id', 'case_id'], 'odrr_continued_case_fk')->references(['organization_id', 'case_id'])->on('order_dispute_decisions')->restrictOnDelete();
            foreach (['requester_id' => 'memberships', 'reviewer_id' => 'memberships', 'approval_id' => 'approval_requests'] as $column => $target) {
                $table->index(['organization_id', $column], 'odrr_'.$column.'_idx');
                $table->foreign(['organization_id', $column], 'odrr_'.$column.'_fk')->references(['organization_id', 'id'])->on($target)->restrictOnDelete();
            }
        });
        Schema::create('order_dispute_release_decisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('release_request_id');
            $table->foreignId('case_id');
            $table->foreignId('reviewer_id');
            $table->unsignedBigInteger('reviewer_user_id');
            $table->string('outcome', 20);
            $table->timestampTz('decided_at');
            $table->unique(['organization_id', 'release_request_id'], 'odrd_request_unique');
            $table->index(['organization_id', 'release_request_id', 'case_id'], 'odrd_request_fk_idx');
            $table->index(['organization_id', 'case_id'], 'odrd_case_idx');
            $table->index(['organization_id', 'reviewer_id'], 'odrd_reviewer_idx');
            $table->foreign(['organization_id', 'release_request_id', 'case_id'], 'odrd_request_fk')->references(['organization_id', 'id', 'case_id'])->on('order_dispute_release_requests')->restrictOnDelete();
            $table->foreign(['organization_id', 'reviewer_id'], 'odrd_reviewer_fk')->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });
        DB::statement("CREATE UNIQUE INDEX odrd_one_approved_release ON order_dispute_release_decisions (organization_id, case_id) WHERE outcome = 'approved'");
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE order_dispute_release_requests ADD CONSTRAINT odrr_review_check CHECK (requester_id <> reviewer_id AND requester_user_id <> reviewer_user_id AND observed_billing_state IN ('collectible','settled') AND observed_verified_received >= 0 AND observed_remaining >= 0 AND expires_at > requested_at AND expires_at <= requested_at + interval '7 days' AND reason_code IN ('evidence_reconciled','dispute_resolved','duplicate_resolved'))");
            DB::statement("ALTER TABLE order_dispute_release_decisions ADD CONSTRAINT odrd_outcome_check CHECK (outcome IN ('approved','rejected'))");
        }
    }

    public function down(): void
    {
        foreach (['order_dispute_release_decisions', 'order_dispute_release_requests'] as $table) {
            if (DB::table($table)->exists()) {
                throw new RuntimeException('Retained dispute release review history prevents schema rollback.');
            }
        }
        Schema::dropIfExists('order_dispute_release_decisions');
        Schema::dropIfExists('order_dispute_release_requests');
    }
};
