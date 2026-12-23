<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('questionnaire_result_publications', function (Blueprint $table): void {
            $table->unique(['organization_id', 'target_id', 'id', 'subject_membership_id'], 'qrp_subject_identity_unique');
            $table->index(['organization_id', 'subject_membership_id', 'target_id', 'version'], 'qrp_subject_desk_idx');
            $table->index(['organization_id', 'audience_membership_id', 'target_id', 'version'], 'qrp_audience_desk_idx');
        });
        Schema::create('questionnaire_result_acknowledgments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('target_id');
            $table->foreignId('publication_id');
            $table->foreignId('subject_membership_id');
            $table->timestampTz('acknowledged_at');
            $scope = ['organization_id', 'target_id', 'publication_id'];
            $table->unique(['organization_id', 'id'], 'qra_identity_unique');
            $table->unique($scope, 'qra_publication_unique');
            $table->index([...$scope, 'subject_membership_id'], 'qra_subject_receipt_idx');
            $table->foreign([...$scope, 'subject_membership_id'], 'qra_subject_receipt_fk')
                ->references(['organization_id', 'target_id', 'id', 'subject_membership_id'])->on('questionnaire_result_publications')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('questionnaire_result_acknowledgments');
        Schema::table('questionnaire_result_publications', function (Blueprint $table): void {
            $table->dropIndex('qrp_subject_desk_idx');
            $table->dropIndex('qrp_audience_desk_idx');
            $table->dropUnique('qrp_subject_identity_unique');
        });
    }
};
