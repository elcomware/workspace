<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('key_results', function (Blueprint $table): void {
            $table->unique(['organization_id', 'id'], 'key_results_org_identity_unique');
        });
        Schema::create('indicator_source_periods', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('indicator_id');
            $table->foreignId('key_result_id')->nullable();
            $table->date('period_start');
            $table->date('period_end');
            $table->string('source', 24);
            $table->string('reducer', 16);
            $table->string('unit', 48);
            $table->string('direction', 16);
            $table->foreignId('configured_by');
            $table->text('reason');
            $table->timestampsTz();
            $table->unique(['organization_id', 'id'], 'indicator_source_org_id_unique');
            $table->unique(['organization_id', 'indicator_id', 'period_start', 'period_end'], 'indicator_source_period_unique');
            $table->index(['organization_id', 'key_result_id'], 'indicator_source_kr_idx');
            $table->index(['organization_id', 'configured_by'], 'indicator_source_actor_idx');
            $table->foreign(['organization_id', 'indicator_id'], 'indicator_source_indicator_fk')->references(['organization_id', 'id'])->on('indicators')->restrictOnDelete();
            $table->foreign(['organization_id', 'key_result_id'], 'indicator_source_kr_fk')->references(['organization_id', 'id'])->on('key_results')->restrictOnDelete();
            $table->foreign(['organization_id', 'configured_by'], 'indicator_source_actor_fk')->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });
        Schema::create('indicator_source_allocations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('source_period_id');
            $table->foreignId('contribution_id');
            $table->foreignId('definition_id');
            $table->string('result_key', 80);
            $table->timestampsTz();
            $table->unique(['organization_id', 'id'], 'indicator_allocation_org_identity_unique');
            $table->unique(['organization_id', 'source_period_id', 'result_key'], 'indicator_allocation_result_unique');
            $table->unique(['organization_id', 'source_period_id', 'contribution_id'], 'indicator_allocation_contribution_unique');
            $table->index(['organization_id', 'contribution_id', 'definition_id'], 'indicator_allocation_definition_idx');
            $table->foreign(['organization_id', 'source_period_id'], 'indicator_allocation_source_fk')->references(['organization_id', 'id'])->on('indicator_source_periods')->restrictOnDelete();
            $table->foreign(['organization_id', 'contribution_id', 'definition_id'], 'indicator_allocation_definition_fk')->references(['organization_id', 'contribution_id', 'id'])->on('contribution_definitions')->restrictOnDelete();
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE indicator_source_periods ADD CONSTRAINT indicator_source_rule_check CHECK (period_start <= period_end AND direction IN ('increase','decrease','maintain') AND ((source = 'manual' AND key_result_id IS NULL AND reducer IN ('latest','sum','average')) OR (source = 'key_result' AND key_result_id IS NOT NULL AND reducer = 'latest') OR (source = 'contribution' AND key_result_id IS NULL AND reducer IN ('single','sum','ratio'))))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('indicator_source_allocations');
        Schema::dropIfExists('indicator_source_periods');
        Schema::table('key_results', fn (Blueprint $table) => $table->dropUnique('key_results_org_identity_unique'));
    }
};
