<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hosted_checkout_dispatch_preflights', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('claim_id');
            $table->foreignId('receivable_entry_id');
            $table->foreignId('receivable_line_id');
            $table->foreignId('clearing_policy_id');
            $table->unsignedInteger('clearing_policy_version');
            $table->foreignId('clearing_approval_id');
            $table->char('digital_snapshot_digest', 64)->nullable();
            $table->char('digital_window_digest', 64)->nullable();
            $table->timestampTz('checked_at');
            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'claim_id'], 'hcdp_claim_unique');
            $table->foreign(['organization_id', 'claim_id'], 'hcdp_claim_fk')->references(['organization_id', 'id'])->on('hosted_checkout_dispatch_claims')->restrictOnDelete();
            // A legacy journal entry alone is not reviewed receivable evidence.
            $table->index(['organization_id', 'receivable_entry_id'], 'hcdp_receivable_entry_idx');
            $table->foreign(['organization_id', 'receivable_entry_id'], 'hcdp_receivable_entry_fk')->references(['organization_id', 'journal_entry_id'])->on('order_receivable_postings')->restrictOnDelete();
            foreach (['receivable_line_id' => 'journal_lines', 'clearing_policy_id' => 'provider_clearing_policy_versions', 'clearing_approval_id' => 'approval_requests'] as $column => $target) {
                $table->index(['organization_id', $column], 'hcdp_'.$column.'_idx');
                $table->foreign(['organization_id', $column], 'hcdp_'.$column.'_fk')->references(['organization_id', 'id'])->on($target)->restrictOnDelete();
            }
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE hosted_checkout_dispatch_preflights ADD CONSTRAINT hcdp_version_check CHECK (clearing_policy_version > 0)');
            DB::statement("ALTER TABLE hosted_checkout_dispatch_preflights ADD CONSTRAINT hcdp_digital_check CHECK ((digital_snapshot_digest IS NULL AND digital_window_digest IS NULL) OR (digital_snapshot_digest IS NOT NULL AND digital_window_digest IS NOT NULL AND digital_snapshot_digest ~ '^[a-f0-9]{64}$' AND digital_window_digest ~ '^[a-f0-9]{64}$'))");
        }
    }

    public function down(): void
    {
        if (DB::table('hosted_checkout_dispatch_preflights')->exists()) {
            throw new RuntimeException('Durable checkout dispatch preflight history must be retained.');
        }
        Schema::dropIfExists('hosted_checkout_dispatch_preflights');
    }
};
