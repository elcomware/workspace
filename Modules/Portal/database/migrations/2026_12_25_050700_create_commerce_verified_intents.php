<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commerce_verified_intents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->uuid('intent_id');
            $table->foreignId('buyer_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('email_fingerprint', 80);
            $table->timestampTz('email_verified_at');
            $table->string('offer_code', 80);
            $table->unsignedBigInteger('purchase_policy_id');
            $table->char('publication_hash', 64);
            $table->unsignedBigInteger('seller_id');
            $table->char('currency', 3);
            $table->unsignedSmallInteger('minor_units');
            $table->decimal('total', 20, 4);
            $table->char('snapshot_digest', 64);
            $table->timestampTz('accepted_at');
            $table->timestampTz('expires_at');
            $table->unsignedBigInteger('consumed_order_id')->nullable();
            $table->timestampTz('consumed_at')->nullable();
            $table->timestampsTz();
            $table->unique(['organization_id', 'intent_id']);
            $table->unique(['organization_id', 'consumed_order_id']);
            $table->index(['buyer_user_id', 'organization_id']);
            $table->foreign(['organization_id', 'consumed_order_id'], 'commerce_intent_order_fk')->references(['organization_id', 'id'])->on('sales_orders')->restrictOnDelete();
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE commerce_verified_intents ADD CONSTRAINT commerce_intent_lifecycle_check CHECK (total > 0 AND minor_units BETWEEN 0 AND 4 AND email_verified_at <= accepted_at AND expires_at > accepted_at AND ((consumed_order_id IS NULL) = (consumed_at IS NULL)) AND (consumed_at IS NULL OR (consumed_at >= accepted_at AND consumed_at < expires_at)))');
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('commerce_verified_intents') && DB::table('commerce_verified_intents')->exists()) {
            throw new RuntimeException('Retained verified commerce intent history prevents schema rollback.');
        }
        Schema::dropIfExists('commerce_verified_intents');
    }
};
