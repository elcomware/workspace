<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('role_assignments', function (Blueprint $table): void {
            $table->foreignId('team_id')->nullable();
            $table->index(['organization_id', 'team_id']);
            $table->foreign(['organization_id', 'team_id'])->references(['organization_id', 'id'])->on('teams')->restrictOnDelete();
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE role_assignments ADD CONSTRAINT role_assignments_one_scope CHECK (unit_id IS NULL OR team_id IS NULL)');
        }
    }

    public function down(): void
    {
        // Keep explicit scope and its audit meaning on source rollback.
    }
};
