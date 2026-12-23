<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('review_questionnaire_reassignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('assignment_id');
            $table->foreignId('template_version_id');
            $table->foreignId('from_employee_id');
            $table->foreignId('from_membership_id');
            $table->foreignId('to_employee_id');
            $table->foreignId('to_membership_id');
            $table->foreignId('changed_by');
            $table->string('role', 16);
            $table->decimal('performance_weight', 7, 4);
            $table->decimal('development_weight', 7, 4);
            $table->string('reason', 500);
            $table->timestampTz('from_assigned_at');
            $table->timestampTz('changed_at');
            $table->index(['organization_id', 'assignment_id', 'id'], 'rq_reassign_history_idx');
            foreach ([
                'assignment_id' => 'review_questionnaire_assignments',
                'template_version_id' => 'review_template_versions',
                'from_employee_id' => 'employees',
                'from_membership_id' => 'memberships',
                'to_employee_id' => 'employees',
                'to_membership_id' => 'memberships',
                'changed_by' => 'memberships',
            ] as $column => $related) {
                $table->foreign(['organization_id', $column], 'rq_reassign_'.$column.'_fk')->references(['organization_id', 'id'])->on($related)->restrictOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('review_questionnaire_reassignments');
    }
};
