<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const REASSIGNMENTS = [
        'template_version_id' => 'rqr_template_idx',
        'from_employee_id' => 'rqr_from_employee_idx',
        'from_membership_id' => 'rqr_from_member_idx',
        'to_employee_id' => 'rqr_to_employee_idx',
        'to_membership_id' => 'rqr_to_member_idx',
        'changed_by' => 'rqr_actor_idx',
    ];

    public function up(): void
    {
        Schema::table('review_questionnaire_reassignments', function (Blueprint $table): void {
            foreach (self::REASSIGNMENTS as $column => $index) {
                $table->index(['organization_id', $column], $index);
            }
        });
        Schema::table('questionnaire_moderation_snapshots', function (Blueprint $table): void {
            $table->index(['organization_id', 'cycle_id', 'launch_id', 'target_id'], 'qms_target_scope_idx');
            $table->index(['organization_id', 'cycle_id', 'template_version_id', 'launch_id'], 'qms_launch_scope_idx');
        });
    }

    public function down(): void
    {
        Schema::table('questionnaire_moderation_snapshots', function (Blueprint $table): void {
            $table->dropIndex('qms_target_scope_idx');
            $table->dropIndex('qms_launch_scope_idx');
        });
        Schema::table('review_questionnaire_reassignments', function (Blueprint $table): void {
            foreach (self::REASSIGNMENTS as $index) {
                $table->dropIndex($index);
            }
        });
    }
};
