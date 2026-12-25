<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('learning_grants', fn (Blueprint $table) => $table->unique(['organization_id', 'id', 'offering_id', 'user_id'], 'learning_grant_paid_identity'));
        Schema::create('learning_paid_policies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('offering_id');
            $table->unsignedBigInteger('purchase_policy_id');
            $table->unsignedBigInteger('offer_id');
            $table->string('offer_code', 180);
            $table->string('publication_hash', 64);
            $table->unsignedBigInteger('seller_id');
            $table->string('currency', 3);
            $table->unsignedSmallInteger('minor_units');
            $table->decimal('total', 20, 4);
            $table->unsignedInteger('hold_minutes');
            $table->unsignedInteger('access_days')->nullable();
            $table->unsignedBigInteger('reviewed_by');
            $table->timestampsTz();
            $table->unique(['organization_id', 'offering_id']);
            $table->unique(['organization_id', 'purchase_policy_id']);
            $table->unique(['organization_id', 'id', 'offering_id']);
            $table->index(['organization_id', 'reviewed_by']);
            $table->foreign(['organization_id', 'offering_id'], 'learning_paid_policy_offering_fk')->references(['organization_id', 'id'])->on('learning_offerings')->restrictOnDelete();
            $table->foreign(['organization_id', 'reviewed_by'], 'learning_paid_policy_actor_fk')->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });
        Schema::create('learning_paid_seats', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('offering_id');
            $table->unsignedBigInteger('policy_id');
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('line_id');
            $table->unsignedBigInteger('account_id');
            $table->foreignId('buyer_user_id')->constrained('users')->restrictOnDelete();
            $table->index('buyer_user_id');
            $table->string('participant_fingerprint', 80);
            $table->ulid('reference')->unique();
            $table->string('claim_digest', 64);
            $table->string('state', 20);
            $table->timestampTz('expires_at');
            $table->foreignId('participant_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->index('participant_user_id');
            $table->unsignedBigInteger('grant_id')->nullable();
            $table->string('settlement_digest', 64)->nullable();
            $table->unsignedInteger('settlement_revision')->nullable();
            $table->timestampsTz();
            $table->unique(['organization_id', 'order_id']);
            $table->unique(['organization_id', 'line_id']);
            $table->unique(['organization_id', 'grant_id']);
            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'offering_id', 'state', 'expires_at'], 'learning_paid_seat_capacity_idx');
            $table->index(['organization_id', 'policy_id', 'offering_id']);
            $table->index(['organization_id', 'grant_id', 'offering_id', 'participant_user_id'], 'learning_paid_seat_grant_idx');
            $table->foreign(['organization_id', 'offering_id'], 'learning_paid_seat_offering_fk')->references(['organization_id', 'id'])->on('learning_offerings')->restrictOnDelete();
            $table->foreign(['organization_id', 'policy_id', 'offering_id'], 'learning_paid_seat_policy_fk')->references(['organization_id', 'id', 'offering_id'])->on('learning_paid_policies')->restrictOnDelete();
            $table->foreign(['organization_id', 'grant_id', 'offering_id', 'participant_user_id'], 'learning_paid_seat_grant_fk')->references(['organization_id', 'id', 'offering_id', 'user_id'])->on('learning_grants')->restrictOnDelete();
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE learning_paid_policies ADD CONSTRAINT learning_paid_policy_check CHECK (hold_minutes BETWEEN 5 AND 10080 AND (access_days IS NULL OR access_days BETWEEN 1 AND 3660) AND total > 0 AND minor_units BETWEEN 0 AND 4)');
            DB::statement("ALTER TABLE learning_paid_seats ADD CONSTRAINT learning_paid_seat_check CHECK (state IN ('held','claimed','review_required') AND ((state = 'claimed' AND grant_id IS NOT NULL AND participant_user_id IS NOT NULL AND settlement_digest IS NOT NULL AND settlement_revision IS NOT NULL) OR (state <> 'claimed' AND grant_id IS NULL AND participant_user_id IS NULL)))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('learning_paid_seats');
        Schema::dropIfExists('learning_paid_policies');
        Schema::table('learning_grants', fn (Blueprint $table) => $table->dropUnique('learning_grant_paid_identity'));
    }
};
