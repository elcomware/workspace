<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('learning_checkout_intents', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('offering_id');
            $table->unsignedBigInteger('paid_policy_id');
            $table->foreignId('buyer_user_id')->constrained('users')->restrictOnDelete();
            $table->index('buyer_user_id');
            $table->string('buyer_fingerprint', 80);
            $table->string('participant_fingerprint', 80);
            $table->string('digest', 64);
            $table->timestampTz('created_at');
            $table->timestampTz('expires_at');
            $table->timestampTz('accepted_at')->nullable();
            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'buyer_user_id', 'expires_at'], 'learning_consent_buyer_expiry_idx');
            $table->index(['organization_id', 'offering_id']);
            $table->index(['organization_id', 'paid_policy_id', 'offering_id'], 'learning_consent_policy_idx');
            $table->foreign(['organization_id', 'offering_id'], 'learning_consent_offering_fk')->references(['organization_id', 'id'])->on('learning_offerings')->restrictOnDelete();
            $table->foreign(['organization_id', 'paid_policy_id', 'offering_id'], 'learning_consent_policy_fk')->references(['organization_id', 'id', 'offering_id'])->on('learning_paid_policies')->restrictOnDelete();
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE learning_checkout_intents ADD CONSTRAINT learning_consent_proof_check CHECK (buyer_fingerprint ~ '^v1:[0-9a-f]{64}$' AND participant_fingerprint ~ '^v1:[0-9a-f]{64}$' AND digest ~ '^[0-9a-f]{64}$' AND expires_at > created_at AND (accepted_at IS NULL OR (accepted_at >= created_at AND accepted_at < expires_at)))");
        }
    }

    public function down(): void
    {
        if (DB::table('learning_checkout_intents')->exists()) {
            throw new RuntimeException('Training consent history must be retained.');
        }
        Schema::dropIfExists('learning_checkout_intents');
    }
};
