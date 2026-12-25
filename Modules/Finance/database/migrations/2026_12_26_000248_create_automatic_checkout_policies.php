<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('automatic_checkout_policies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('legal_entity_id');
            $table->char('scope_key', 64);
            $table->unsignedBigInteger('source_order_id');
            $table->char('currency', 3);
            $table->unsignedInteger('version');
            $table->foreignId('predecessor_id')->nullable();
            $table->foreignId('income_policy_id');
            $table->foreignId('clearing_policy_id');
            $table->foreignId('activation_id');
            $table->string('provider', 64);
            $table->string('merchant', 128);
            $table->string('mode', 32);
            $table->date('effective_from');
            $table->date('effective_to');
            $table->unsignedSmallInteger('due_days');
            $table->char('locale', 2);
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
            $table->unique(['organization_id', 'legal_entity_id', 'scope_key', 'version'], 'acp_version_unique');
            $table->unique(['organization_id', 'approval_id'], 'acp_approval_unique');
            foreach (['legal_entity_id' => 'legal_entities', 'predecessor_id' => 'automatic_checkout_policies', 'income_policy_id' => 'order_receivable_policies', 'clearing_policy_id' => 'provider_clearing_policy_versions', 'author_id' => 'memberships', 'reviewer_id' => 'memberships', 'approval_id' => 'approval_requests', 'revoked_by' => 'memberships'] as $column => $target) {
                $table->index(['organization_id', $column], 'acp_'.$column.'_idx');
                $table->foreign(['organization_id', $column], 'acp_'.$column.'_fk')->references(['organization_id', 'id'])->on($target)->restrictOnDelete();
            }
            $table->index(['organization_id', 'legal_entity_id', 'activation_id'], 'acp_activation_idx');
            $table->foreign(['organization_id', 'legal_entity_id', 'activation_id'], 'acp_activation_fk')
                ->references(['organization_id', 'legal_entity_id', 'id'])->on('reviewed_invoice_tax_activations')->restrictOnDelete();
        });
        DB::statement("CREATE UNIQUE INDEX acp_active_scope ON automatic_checkout_policies (organization_id, legal_entity_id, scope_key) WHERE status IN ('pending','approved')");
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE automatic_checkout_policies ADD CONSTRAINT acp_fields_check CHECK (scope_key ~ '^[0-9a-f]{64}$' AND source_order_id > 0 AND version > 0 AND mode = 'sandbox' AND locale IN ('en','fr') AND author_id <> reviewer_id AND due_days BETWEEN 0 AND 365 AND effective_from <= effective_to AND ((version = 1 AND predecessor_id IS NULL) OR (version > 1 AND predecessor_id IS NOT NULL)))");
            DB::statement("ALTER TABLE automatic_checkout_policies ADD CONSTRAINT acp_status_check CHECK (status IN ('pending','approved','rejected','revoked') AND ((status = 'pending' AND decided_at IS NULL) OR (status <> 'pending' AND decided_at IS NOT NULL AND approval_id IS NOT NULL AND binding IS NOT NULL)) AND ((status = 'revoked' AND revoked_at IS NOT NULL AND revoked_by IS NOT NULL) OR (status <> 'revoked' AND revoked_at IS NULL AND revoked_by IS NULL)))");
        }
    }

    public function down(): void
    {
        if (DB::table('automatic_checkout_policies')->exists()) {
            throw new RuntimeException('Reviewed automatic checkout policy history must be retained.');
        }
        Schema::dropIfExists('automatic_checkout_policies');
    }
};
