<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const array DEFINITIONS = [
        'access.staff_invitations.view' => 'View staff invitations',
        'access.staff_invitations.revoke' => 'Revoke pending staff invitations',
        'access.staff_invitations.manage' => 'View staff invitations',
        'access.staff_invitations.*' => 'All registered staff invitation operations',
    ];

    public function up(): void
    {
        Schema::table('invitations', function (Blueprint $table): void {
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampTz('scheduled_expires_at')->nullable();
            $table->foreignId('revoked_by')->nullable();
            $table->string('revocation_reason', 500)->nullable();
            $table->index(['organization_id', 'revoked_by']);
            $table->index(['organization_id', 'expires_at', 'id'], 'staff_invite_expiry_idx');
            $table->foreign(['organization_id', 'revoked_by'])->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE invitations ADD CONSTRAINT staff_invites_revocation_shape CHECK ((revoked_at IS NULL AND revoked_by IS NULL AND revocation_reason IS NULL AND scheduled_expires_at IS NULL) OR (revoked_at IS NOT NULL AND revoked_by IS NOT NULL AND revocation_reason IS NOT NULL AND scheduled_expires_at IS NOT NULL AND accepted_at IS NULL))');
        }
        DB::table('organizations')->select('id')->orderBy('id')->chunkById(100, function ($organizations): void {
            foreach ($organizations as $organization) {
                $now = now();
                $rows = [];
                foreach (self::DEFINITIONS as $code => $description) {
                    $rows[] = ['organization_id' => $organization->id, 'code' => $code, 'description' => $description, 'created_at' => $now, 'updated_at' => $now];
                }
                DB::table('permissions')->insertOrIgnore($rows);
                $ids = DB::table('permissions')->where('organization_id', $organization->id)->whereIn('code', ['access.staff_invitations.view', 'access.staff_invitations.revoke'])->pluck('id')->all();
                DB::table('roles')->where('organization_id', $organization->id)->whereExists(function ($query): void {
                    $query->selectRaw('1')->from('role_permissions as rp')
                        ->join('permissions as p', fn ($join) => $join->on('p.organization_id', 'rp.organization_id')->on('p.id', 'rp.permission_id'))
                        ->whereColumn('rp.organization_id', 'roles.organization_id')->whereColumn('rp.role_id', 'roles.id')
                        ->whereIn('p.code', ['access.manage', 'invitations.manage']);
                })->select('id')->orderBy('id')->chunkById(100, function ($roles) use ($organization, $ids, $now): void {
                    $rows = [];
                    foreach ($roles as $role) {
                        foreach ($ids as $permission) {
                            $rows[] = ['organization_id' => $organization->id, 'role_id' => $role->id, 'permission_id' => $permission, 'created_at' => $now, 'updated_at' => $now];
                        }
                    }
                    DB::table('role_permissions')->insertOrIgnore($rows);
                });
            }
        });
    }

    public function down(): void
    {
        // Do not erase revocations, or the scope and evidence of delegated authority.
    }
};
