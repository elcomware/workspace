<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('review_questionnaire_targets', function (Blueprint $table): void {
            // No backfill: an employee's current account is not proof of their launch identity.
            $table->foreignId('subject_membership_id_at_launch')->nullable();
            $table->index(['organization_id', 'subject_membership_id_at_launch'], 'rq_target_launch_subject_idx');
            $table->foreign(['organization_id', 'subject_membership_id_at_launch'], 'rq_target_launch_subject_fk')->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('review_questionnaire_targets', function (Blueprint $table): void {
            if (Schema::getConnection()->getDriverName() === 'sqlite') {
                $table->dropForeign(['organization_id', 'subject_membership_id_at_launch']);
            } else {
                $table->dropForeign('rq_target_launch_subject_fk');
            }
            $table->dropIndex('rq_target_launch_subject_idx');
            $table->dropColumn('subject_membership_id_at_launch');
        });
    }
};
