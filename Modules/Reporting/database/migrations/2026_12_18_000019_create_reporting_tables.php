<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('name', 140);
            $table->foreignId('owner_id');
            $table->string('source', 80);
            $table->string('chart_type', 40);
            $table->jsonb('filters');
            $table->string('scope', 32);
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'owner_id']);
            $table->foreign(['organization_id', 'owner_id'])
                ->references(['organization_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
        });

        Schema::create('report_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('report_id');
            $table->foreignId('requested_by');
            $table->timestampTz('generated_at');
            $table->foreignId('file_id')->nullable();
            $table->jsonb('parameters');
            $table->string('status', 24);
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'report_id']);
            $table->index(['organization_id', 'requested_by']);
            $table->index(['organization_id', 'file_id']);
            $table->foreign(['organization_id', 'report_id'])
                ->references(['organization_id', 'id'])
                ->on('reports')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'requested_by'])
                ->references(['organization_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'file_id'])
                ->references(['organization_id', 'id'])
                ->on('assets')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_runs');
        Schema::dropIfExists('reports');
    }
};
