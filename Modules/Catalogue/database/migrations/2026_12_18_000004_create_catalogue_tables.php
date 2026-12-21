<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_groups', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('code', 40);
            $table->string('name', 140);
            $table->text('description');
            $table->string('strategy', 48);
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'code']);
        });

        Schema::create('offers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('group_id');
            $table->string('code', 48);
            $table->string('name', 180);
            $table->text('description');
            $table->text('before_sale');
            $table->text('after_sale');
            $table->string('delivery_kind', 24);
            $table->boolean('active');
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'code']);
            $table->index(['organization_id', 'group_id']);
            $table->foreign(['organization_id', 'group_id'])
                ->references(['organization_id', 'id'])
                ->on('service_groups')
                ->restrictOnDelete();
        });

        Schema::create('offer_prices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('offer_id');
            $table->char('currency', 3);
            $table->decimal('amount', 20, 4);
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->string('unit', 32);
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'offer_id', 'currency', 'effective_from', 'unit']);
            $table->foreign(['organization_id', 'offer_id'])
                ->references(['organization_id', 'id'])
                ->on('offers')
                ->restrictOnDelete();
        });

        Schema::create('offer_outputs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('offer_id');
            $table->string('title', 180);
            $table->string('medium', 32);
            $table->text('acceptance');
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'offer_id']);
            $table->foreign(['organization_id', 'offer_id'])
                ->references(['organization_id', 'id'])
                ->on('offers')
                ->restrictOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE offer_prices ADD CONSTRAINT offer_prices_amount_dates_check CHECK (amount >= 0 AND (effective_to IS NULL OR effective_to >= effective_from))');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('offer_outputs');
        Schema::dropIfExists('offer_prices');
        Schema::dropIfExists('offers');
        Schema::dropIfExists('service_groups');
    }
};
