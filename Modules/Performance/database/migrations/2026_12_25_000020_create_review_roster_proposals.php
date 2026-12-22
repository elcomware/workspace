<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('review_roster_proposals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('scope', 24);
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->date('as_of');
            $table->boolean('include_descendants')->default(false);
            $table->char('preview_hash', 64);
            $table->char('confirmation_hash', 64);
            $table->foreignId('confirmed_by');
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();
            $table->unique(['organization_id', 'id'], 'roster_proposal_org_id_unique');
            $table->unique(['organization_id', 'confirmation_hash'], 'roster_proposal_hash_unique');
            $table->index(['organization_id', 'confirmed_by'], 'roster_proposal_actor_idx');
            $table->foreign(['organization_id', 'confirmed_by'], 'roster_proposal_actor_fk')->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });
        Schema::create('review_roster_proposal_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('proposal_id');
            $table->foreignId('employee_id');
            $table->foreignId('suggested_manager_id')->nullable();
            $table->string('manager_source', 24);
            $table->foreignId('manager_id');
            $table->foreignId('peer_id');
            $table->text('override_reason')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['organization_id', 'proposal_id', 'employee_id'], 'roster_entry_subject_unique');
            $table->foreign(['organization_id', 'proposal_id'], 'roster_entry_proposal_fk')->references(['organization_id', 'id'])->on('review_roster_proposals')->restrictOnDelete();
            foreach (['employee_id', 'suggested_manager_id', 'manager_id', 'peer_id'] as $column) {
                $table->index(['organization_id', $column], 'roster_entry_'.$column.'_idx');
                $table->foreign(['organization_id', $column], 'roster_entry_'.$column.'_fk')->references(['organization_id', 'id'])->on('employees')->restrictOnDelete();
            }
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE review_roster_proposals ADD CONSTRAINT roster_proposal_scope_check CHECK ((scope = 'organization' AND subject_id IS NULL) OR (scope IN ('individual', 'team', 'unit') AND subject_id IS NOT NULL))");
            DB::statement('ALTER TABLE review_roster_proposal_entries ADD CONSTRAINT roster_entry_distinct_reviewers_check CHECK (employee_id <> manager_id AND employee_id <> peer_id AND manager_id <> peer_id)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('review_roster_proposal_entries');
        Schema::dropIfExists('review_roster_proposals');
    }
};
