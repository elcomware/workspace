<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_permission_grants', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('member_id');
            $table->foreignId('permission_id');
            $table->foreignId('unit_id')->nullable();
            $table->foreignId('team_id')->nullable();
            $table->foreignId('granted_by');
            $table->foreignId('revoked_by')->nullable();
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at')->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->string('reason', 500);
            $table->string('revocation_reason', 500)->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();
            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'member_id', 'revoked_at', 'starts_at']);
            $table->index(['organization_id', 'permission_id']);
            $table->index(['organization_id', 'unit_id']);
            $table->index(['organization_id', 'team_id']);
            $table->index(['organization_id', 'granted_by']);
            $table->index(['organization_id', 'revoked_by']);
            foreach (['member_id' => 'memberships', 'permission_id' => 'permissions', 'unit_id' => 'units', 'team_id' => 'teams', 'granted_by' => 'memberships', 'revoked_by' => 'memberships'] as $column => $target) {
                $table->foreign(['organization_id', $column])->references(['organization_id', 'id'])->on($target)->restrictOnDelete();
            }
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE member_permission_grants ADD CONSTRAINT member_permission_grants_one_scope CHECK (unit_id IS NULL OR team_id IS NULL)');
            DB::statement('ALTER TABLE member_permission_grants ADD CONSTRAINT member_permission_grants_window CHECK (ends_at IS NULL OR ends_at > starts_at)');
            DB::statement('ALTER TABLE member_permission_grants ADD CONSTRAINT member_permission_grants_revocation CHECK ((revoked_at IS NULL AND revoked_by IS NULL AND revocation_reason IS NULL) OR (revoked_at IS NOT NULL AND revoked_by IS NOT NULL AND revocation_reason IS NOT NULL))');
        }
    }

    public function down(): void
    {
        // Retain permission history across source rollback.
    }
};
