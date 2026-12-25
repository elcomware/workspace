<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sales_order_lines') || ! Schema::hasTable('commerce_verified_intents')) {
            return;
        }
        // Exact line identity, not merely matching one tenant's unrelated order and line.
        Schema::table('sales_order_lines', function (Blueprint $table): void {
            $table->unique(['organization_id', 'sales_order_id', 'id'], 'commerce_grant_exact_line_identity');
        });
        Schema::table('commerce_verified_intents', function (Blueprint $table): void {
            $table->unique(['organization_id', 'consumed_order_id', 'intent_id'], 'commerce_grant_exact_intent_identity');
        });
        Schema::create('commerce_entitlement_grants', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('line_id');
            $table->foreignId('buyer_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('intent_id');
            $table->unsignedInteger('generation');
            $table->unsignedBigInteger('purchase_policy_id');
            $table->char('snapshot_digest', 64);
            $table->string('fulfilment', 24);
            $table->jsonb('delivery');
            // Finance evidence is opaque to Portal; no copied payment or ledger state.
            $table->unsignedBigInteger('invoice_id');
            $table->unsignedBigInteger('seller_id');
            $table->unsignedBigInteger('account_id');
            $table->char('currency', 3);
            $table->unsignedSmallInteger('minor_units');
            $table->decimal('total', 20, 4);
            $table->char('evidence_digest', 64);
            $table->unsignedBigInteger('evidence_revision');
            $table->timestampTz('verified_full_at', 6);
            $table->string('window_policy_version', 100);
            $table->char('window_policy_digest', 64);
            $table->string('start_basis', 32);
            $table->timestampTz('starts_at', 6);
            $table->timestampTz('expires_at', 6)->nullable();
            $table->timestampTz('issued_at', 6);
            $table->timestampsTz(6);
            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'order_id', 'line_id', 'generation'], 'commerce_grant_line_generation');
            $table->index(['organization_id', 'order_id', 'intent_id'], 'commerce_grant_order_intent_index');
            $table->index('buyer_user_id');
            $table->foreign(['organization_id', 'order_id', 'line_id'], 'commerce_grant_exact_line_fk')
                ->references(['organization_id', 'sales_order_id', 'id'])->on('sales_order_lines')->restrictOnDelete();
            $table->foreign(['organization_id', 'order_id', 'intent_id'], 'commerce_grant_intent_fk')
                ->references(['organization_id', 'consumed_order_id', 'intent_id'])->on('commerce_verified_intents')->restrictOnDelete();
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE commerce_entitlement_grants ADD CONSTRAINT commerce_grant_terms_check CHECK (generation >= 1 AND total > 0 AND minor_units BETWEEN 0 AND 4 AND evidence_revision > 0 AND invoice_id > 0 AND seller_id > 0 AND account_id > 0 AND evidence_digest ~ '^[a-f0-9]{64}$' AND window_policy_digest ~ '^[a-f0-9]{64}$' AND snapshot_digest ~ '^[a-f0-9]{64}$' AND start_basis = 'verified_settlement' AND starts_at = verified_full_at AND issued_at >= starts_at AND (expires_at IS NULL OR expires_at > starts_at) AND fulfilment IN ('software','template','premium','generation') AND (expires_at IS NOT NULL OR fulfilment IN ('software','template')) AND jsonb_typeof(delivery) = 'object')");
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('commerce_entitlement_grants')) {
            return;
        }
        if (DB::table('commerce_entitlement_grants')->exists()) {
            throw new RuntimeException('Retained commerce entitlement history prevents schema rollback.');
        }
        Schema::dropIfExists('commerce_entitlement_grants');
        Schema::table('sales_order_lines', function (Blueprint $table): void {
            $table->dropUnique('commerce_grant_exact_line_identity');
        });
        Schema::table('commerce_verified_intents', function (Blueprint $table): void {
            $table->dropUnique('commerce_grant_exact_intent_identity');
        });
    }
};
