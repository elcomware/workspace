<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('automatic_checkout_executions', function (Blueprint $table): void {
            $table->string('purpose', 16)->default('digital');
            $table->char('training_seat_digest', 64)->nullable();
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE automatic_checkout_executions ADD CONSTRAINT ace_purpose_check CHECK ((purpose = 'digital' AND training_seat_digest IS NULL) OR (purpose = 'training' AND training_seat_digest IS NOT NULL AND training_seat_digest ~ '^[a-f0-9]{64}$'))");
        }
    }

    public function down(): void
    {
        if (DB::table('automatic_checkout_executions')->where('purpose', 'training')->exists()) {
            throw new RuntimeException('Training checkout execution evidence must be retained.');
        }
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE automatic_checkout_executions DROP CONSTRAINT ace_purpose_check');
        }
        Schema::table('automatic_checkout_executions', function (Blueprint $table): void {
            $table->dropColumn(['purpose', 'training_seat_digest']);
        });
    }
};
