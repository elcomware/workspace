<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('learning_paid_seat_reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('seat_id');
            $table->unsignedBigInteger('actor_id');
            $table->unsignedInteger('revision');
            $table->string('decision', 24);
            $table->string('from_state', 24);
            $table->string('to_state', 24);
            $table->string('reason', 500);
            $table->timestampTz('created_at');
            $table->unique(['organization_id', 'seat_id', 'revision'], 'learning_paid_seat_review_revision');
            $table->index(['organization_id', 'actor_id']);
            $table->foreign(['organization_id', 'seat_id'], 'learning_paid_review_seat_fk')->references(['organization_id', 'id'])->on('learning_paid_seats')->restrictOnDelete();
            $table->foreign(['organization_id', 'actor_id'], 'learning_paid_review_actor_fk')->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE learning_paid_seats DROP CONSTRAINT learning_paid_seat_check');
            DB::statement("ALTER TABLE learning_paid_seats ADD CONSTRAINT learning_paid_seat_check CHECK (state IN ('held','claimed','review_required','waitlisted','finance_review') AND ((state = 'claimed' AND grant_id IS NOT NULL AND participant_user_id IS NOT NULL AND settlement_digest IS NOT NULL AND settlement_revision IS NOT NULL) OR (state <> 'claimed' AND grant_id IS NULL AND participant_user_id IS NULL)))");
            DB::statement("ALTER TABLE learning_paid_seat_reviews ADD CONSTRAINT learning_paid_review_check CHECK (revision > 0 AND decision IN ('promote','waitlist','refer_finance'))");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            // A populated new state cannot be silently discarded on rollback.
            DB::statement('ALTER TABLE learning_paid_seats DROP CONSTRAINT learning_paid_seat_check');
            DB::statement("ALTER TABLE learning_paid_seats ADD CONSTRAINT learning_paid_seat_check CHECK (state IN ('held','claimed','review_required') AND ((state = 'claimed' AND grant_id IS NOT NULL AND participant_user_id IS NOT NULL AND settlement_digest IS NOT NULL AND settlement_revision IS NOT NULL) OR (state <> 'claimed' AND grant_id IS NULL AND participant_user_id IS NULL)))");
        }
        Schema::dropIfExists('learning_paid_seat_reviews');
    }
};
