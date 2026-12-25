<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('automatic_buyer_checkout_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('order_id');
            $table->foreignId('buyer_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->index('buyer_user_id');
            $table->unsignedInteger('generation');
            $table->string('state', 16);
            $table->timestampTz('queued_at');
            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'order_id'], 'abcr_order_unique');
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE automatic_buyer_checkout_requests ADD CONSTRAINT abcr_state_check CHECK (generation > 0 AND order_id > 0 AND state IN ('queued','retry','finished'))");
        }
    }

    public function down(): void
    {
        if (DB::table('automatic_buyer_checkout_requests')->exists()) {
            throw new RuntimeException('Durable automatic checkout requests must be retained.');
        }
        Schema::dropIfExists('automatic_buyer_checkout_requests');
    }
};
