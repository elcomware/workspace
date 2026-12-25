<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE learning_paid_seats DROP CONSTRAINT learning_paid_seat_check');
            DB::statement("ALTER TABLE learning_paid_seats ADD CONSTRAINT learning_paid_seat_check CHECK (state IN ('held','paid','claimed','review_required','waitlisted','finance_review') AND ((state = 'claimed' AND grant_id IS NOT NULL AND participant_user_id IS NOT NULL AND settlement_digest IS NOT NULL AND settlement_revision IS NOT NULL) OR (state <> 'claimed' AND grant_id IS NULL AND participant_user_id IS NULL)) AND (state <> 'paid' OR (settlement_digest IS NOT NULL AND settlement_revision IS NOT NULL AND settlement_revision > 0)))");
        }
    }

    public function down(): void
    {
        if (DB::table('learning_paid_seats')->where('state', 'paid')->exists()) {
            throw new RuntimeException('Paid unclaimed seats require their retained capacity state.');
        }
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE learning_paid_seats DROP CONSTRAINT learning_paid_seat_check');
            DB::statement("ALTER TABLE learning_paid_seats ADD CONSTRAINT learning_paid_seat_check CHECK (state IN ('held','claimed','review_required','waitlisted','finance_review') AND ((state = 'claimed' AND grant_id IS NOT NULL AND participant_user_id IS NOT NULL AND settlement_digest IS NOT NULL AND settlement_revision IS NOT NULL) OR (state <> 'claimed' AND grant_id IS NULL AND participant_user_id IS NULL)))");
        }
    }
};
