<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** @var list<string> */
    private const array KNOWN_COUNTRY_PACKS = [
        'TG',
        'BJ',
        'CI',
        'SN',
        'GW',
        'BF',
        'ML',
        'NE',
        'GN',
        'GH',
        'NG',
        'LR',
        'SL',
        'GM',
        'CV',
    ];

    public function up(): void
    {
        Schema::create('legal_entities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('name', 160);
            $table->string('legal_form', 16);
            $table->char('country', 2);
            $table->char('currency', 3);
            $table->string('pack_code', 32);
            $table->smallInteger('fiscal_year_start_month')->default(1);
            $table->string('tax_id', 40)->nullable();
            $table->string('registration_number', 60)->nullable();
            $table->string('address', 300)->nullable();
            $table->boolean('is_primary')->default(false);
            $table->string('status', 16)->default('active');
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'status', 'is_primary', 'name'], 'legal_entities_list_index');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE legal_entities ADD CONSTRAINT legal_entities_legal_form_check CHECK (legal_form IN ('SA', 'SAS', 'SARL', 'SARLU', 'SNC', 'SCS', 'GIE', 'EI', 'OTHER'))");
            DB::statement('ALTER TABLE legal_entities ADD CONSTRAINT legal_entities_fiscal_year_start_month_check CHECK (fiscal_year_start_month BETWEEN 1 AND 12)');
            DB::statement("ALTER TABLE legal_entities ADD CONSTRAINT legal_entities_status_check CHECK (status IN ('active', 'archived'))");
        }

        DB::statement('CREATE UNIQUE INDEX legal_entities_one_primary ON legal_entities (organization_id) WHERE is_primary');

        $this->backfillPrimaryEntities();
        $this->syncEntitiesManagePermission();
    }

    public function down(): void
    {
        Schema::dropIfExists('legal_entities');

        if (Schema::hasTable('permissions') && Schema::hasTable('role_permissions')) {
            $permissionIds = DB::table('permissions')->where('code', 'entities.manage')->pluck('id')->all();
            if ($permissionIds !== []) {
                DB::table('role_permissions')->whereIn('permission_id', $permissionIds)->delete();
                DB::table('permissions')->whereIn('id', $permissionIds)->delete();
            }
        }
    }

    private function backfillPrimaryEntities(): void
    {
        $organizations = DB::table('organizations')->select(['id', 'name', 'currency'])->get();

        foreach ($organizations as $organization) {
            $exists = DB::table('legal_entities')->where('organization_id', $organization->id)->exists();
            if ($exists) {
                continue;
            }

            $locationCountry = DB::table('locations')
                ->where('organization_id', $organization->id)
                ->orderBy('id')
                ->value('country');
            $country = is_string($locationCountry) && trim($locationCountry) !== ''
                ? strtoupper(trim($locationCountry))
                : 'TG';

            if (! in_array($country, self::KNOWN_COUNTRY_PACKS, true)) {
                $country = 'TG';
            }

            $packCode = $country;

            $now = now();
            DB::table('legal_entities')->insert([
                'organization_id' => $organization->id,
                'name' => mb_substr((string) $organization->name, 0, 160),
                'legal_form' => 'OTHER',
                'country' => $country,
                'currency' => strtoupper((string) $organization->currency),
                'pack_code' => $packCode,
                'fiscal_year_start_month' => 1,
                'tax_id' => null,
                'registration_number' => null,
                'address' => null,
                'is_primary' => true,
                'status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    private function syncEntitiesManagePermission(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('role_permissions')) {
            return;
        }

        $organizations = DB::table('organizations')->pluck('id');
        foreach ($organizations as $organizationId) {
            $permissionId = DB::table('permissions')
                ->where('organization_id', $organizationId)
                ->where('code', 'entities.manage')
                ->value('id');

            if ($permissionId === null) {
                $now = now();
                $permissionId = DB::table('permissions')->insertGetId([
                    'organization_id' => $organizationId,
                    'code' => 'entities.manage',
                    'description' => 'Create and edit legal entities and choose their jurisdiction pack',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $financePermissionId = DB::table('permissions')
                ->where('organization_id', $organizationId)
                ->where('code', 'finance.manage')
                ->value('id');

            if ($financePermissionId === null) {
                continue;
            }

            $roleIds = DB::table('role_permissions')
                ->where('organization_id', $organizationId)
                ->where('permission_id', $financePermissionId)
                ->pluck('role_id');

            foreach ($roleIds as $roleId) {
                $exists = DB::table('role_permissions')
                    ->where('organization_id', $organizationId)
                    ->where('role_id', $roleId)
                    ->where('permission_id', $permissionId)
                    ->exists();

                if (! $exists) {
                    $now = now();
                    DB::table('role_permissions')->insert([
                        'organization_id' => $organizationId,
                        'role_id' => $roleId,
                        'permission_id' => $permissionId,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        }
    }
};
