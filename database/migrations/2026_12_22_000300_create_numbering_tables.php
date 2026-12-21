<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('legal_entities', function (Blueprint $table): void {
            $table->string('code', 8)->nullable()->after('name');
        });

        $this->backfillEntityCodes();

        Schema::table('legal_entities', function (Blueprint $table): void {
            $table->unique(['organization_id', 'code'], 'legal_entities_org_code_unique');
        });

        Schema::create('numbering_schemes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('document_type', 40);
            $table->unsignedBigInteger('legal_entity_id')->nullable();
            $table->string('pattern', 80);
            $table->string('reset', 16);
            $table->unsignedInteger('start_at')->default(1);
            $table->boolean('active')->default(true);
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'document_type']);
            $table->foreign(['organization_id', 'legal_entity_id'])
                ->references(['organization_id', 'id'])
                ->on('legal_entities')
                ->restrictOnDelete();
        });

        DB::statement('CREATE UNIQUE INDEX numbering_schemes_type_entity_unique ON numbering_schemes (organization_id, document_type, COALESCE(legal_entity_id, 0))');

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE numbering_schemes ADD CONSTRAINT numbering_schemes_reset_check CHECK (reset IN ('never', 'yearly', 'monthly', 'fiscal_year'))");
            DB::statement('ALTER TABLE numbering_schemes ADD CONSTRAINT numbering_schemes_start_at_check CHECK (start_at >= 1)');
        }

        Schema::create('numbering_counters', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('scheme_id');
            $table->string('period_key', 16);
            $table->string('scope_key', 40)->default('');
            $table->unsignedBigInteger('last_value')->default(0);
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['scheme_id', 'period_key', 'scope_key']);
            $table->index(['organization_id', 'scheme_id']);
            $table->foreign(['organization_id', 'scheme_id'])
                ->references(['organization_id', 'id'])
                ->on('numbering_schemes')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('numbering_counters');
        Schema::dropIfExists('numbering_schemes');

        Schema::table('legal_entities', function (Blueprint $table): void {
            $table->dropUnique('legal_entities_org_code_unique');
            $table->dropColumn('code');
        });
    }

    /** Codes look like TG1, TG2, BJ1: the country plus a running number per country and organisation. */
    private function backfillEntityCodes(): void
    {
        $counts = [];
        $rows = DB::table('legal_entities')->orderBy('organization_id')->orderBy('id')->get(['id', 'organization_id', 'country']);

        foreach ($rows as $row) {
            $key = $row->organization_id.'|'.$row->country;
            $counts[$key] = ($counts[$key] ?? 0) + 1;

            DB::table('legal_entities')->where('id', $row->id)->update([
                'code' => strtoupper((string) $row->country).$counts[$key],
            ]);
        }
    }
};
