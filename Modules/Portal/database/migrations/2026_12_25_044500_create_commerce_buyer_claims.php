<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commerce_buyer_claims', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_id');
            $table->foreignId('account_id');
            $table->foreignId('contact_id');
            $table->foreignId('target_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->char('email_fingerprint', 64);
            $table->char('token_hash', 64)->unique();
            $table->foreignId('issued_by');
            $table->timestampTz('issued_at');
            $table->timestampTz('expires_at');
            $table->timestampTz('redeemed_at')->nullable();
            $table->foreignId('revoked_by')->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampsTz();
            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'order_id', 'id'], 'buyer_claim_org_order_id_unique');
            $table->index(['organization_id', 'account_id']);
            $table->index(['organization_id', 'contact_id']);
            $table->index(['organization_id', 'issued_by']);
            $table->index(['organization_id', 'revoked_by']);
            $table->index('target_user_id');
            $table->foreign(['organization_id', 'order_id'])->references(['organization_id', 'id'])->on('sales_orders')->restrictOnDelete();
            $table->foreign(['organization_id', 'account_id'])->references(['organization_id', 'id'])->on('accounts')->restrictOnDelete();
            $table->foreign(['organization_id', 'contact_id'])->references(['organization_id', 'id'])->on('contacts')->restrictOnDelete();
            $table->foreign(['organization_id', 'issued_by'])->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
            $table->foreign(['organization_id', 'revoked_by'])->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });
        Schema::create('commerce_buyer_bindings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_id');
            $table->foreignId('claim_id');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('verified_at');
            $table->foreignId('revoked_by')->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampsTz();
            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'order_id']);
            $table->index(['organization_id', 'order_id', 'claim_id'], 'buyer_binding_org_order_claim_idx');
            $table->index(['organization_id', 'revoked_by']);
            $table->index(['user_id', 'organization_id']);
            $table->foreign(['organization_id', 'order_id'])->references(['organization_id', 'id'])->on('sales_orders')->restrictOnDelete();
            $table->foreign(['organization_id', 'order_id', 'claim_id'], 'buyer_binding_order_claim_fk')->references(['organization_id', 'order_id', 'id'])->on('commerce_buyer_claims')->restrictOnDelete();
            $table->foreign(['organization_id', 'revoked_by'])->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });
        DB::statement('CREATE UNIQUE INDEX buyer_claim_one_pending ON commerce_buyer_claims (organization_id, order_id) WHERE redeemed_at IS NULL AND revoked_at IS NULL');
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE commerce_buyer_claims ADD CONSTRAINT buyer_claim_lifecycle_check CHECK (expires_at > issued_at AND (redeemed_at IS NULL OR (redeemed_at >= issued_at AND redeemed_at < expires_at)) AND (revoked_by IS NULL) = (revoked_at IS NULL) AND revoked_at >= issued_at AND NOT (redeemed_at IS NOT NULL AND revoked_at IS NOT NULL))');
            DB::statement('ALTER TABLE commerce_buyer_bindings ADD CONSTRAINT buyer_binding_revocation_check CHECK ((revoked_by IS NULL) = (revoked_at IS NULL) AND revoked_at >= verified_at)');
        }
    }

    public function down(): void
    {
        if ((Schema::hasTable('commerce_buyer_bindings') && DB::table('commerce_buyer_bindings')->exists()) || (Schema::hasTable('commerce_buyer_claims') && DB::table('commerce_buyer_claims')->exists())) {
            throw new RuntimeException('Retained commerce buyer proof or binding history prevents schema rollback.');
        }
        Schema::dropIfExists('commerce_buyer_bindings');
        Schema::dropIfExists('commerce_buyer_claims');
    }
};
