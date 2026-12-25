<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('learning_checkout_intents', function (Blueprint $table): void {
            // No retroactive identity assertion for historical consent.
            $table->timestampTz('buyer_verified_at')->nullable();
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE learning_checkout_intents ADD CONSTRAINT learning_checkout_buyer_epoch_check CHECK (buyer_verified_at IS NULL OR buyer_verified_at <= created_at)');
        }
    }

    public function down(): void
    {
        if (DB::table('learning_checkout_intents')->whereNotNull('buyer_verified_at')->exists()) {
            throw new RuntimeException('Verified training buyer provenance must be retained.');
        }
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE learning_checkout_intents DROP CONSTRAINT learning_checkout_buyer_epoch_check');
        }
        Schema::table('learning_checkout_intents', function (Blueprint $table): void {
            $table->dropColumn('buyer_verified_at');
        });
    }
};
