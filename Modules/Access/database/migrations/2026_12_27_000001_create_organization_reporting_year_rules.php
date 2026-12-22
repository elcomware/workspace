<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organization_reporting_year_rules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('start_month');
            $table->date('effective_from');
            $table->foreignId('recorded_by');
            $table->timestampTz('recorded_at');
            $table->unique(['organization_id', 'effective_from'], 'ory_effective');
            $table->index(['organization_id', 'recorded_by'], 'ory_actor');
            $table->foreign(['organization_id', 'recorded_by'], 'ory_actor_fk')
                ->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE organization_reporting_year_rules ADD CONSTRAINT ory_start_month CHECK (start_month BETWEEN 1 AND 12)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('organization_reporting_year_rules');
    }
};
