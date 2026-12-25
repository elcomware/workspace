<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media_digital_releases', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('item_id');
            $table->foreignId('version_id');
            $table->foreignId('rights_id');
            $table->foreignId('evidence_version_id');
            $table->foreignId('scan_id');
            $table->string('label', 80);
            $table->char('content_fingerprint', 64);
            $table->char('rights_fingerprint', 64);
            $table->char('scan_fingerprint', 64);
            $table->foreignId('approved_by');
            $table->timestampTz('approved_at');
            $table->foreignId('withdrawn_by')->nullable();
            $table->timestampTz('withdrawn_at')->nullable();
            $table->timestampsTz();
            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'version_id', 'label'], 'media_digital_release_version_label_unique');
            $table->index(['organization_id', 'item_id', 'version_id'], 'media_digital_release_item_version_idx');
            $table->index(['organization_id', 'version_id', 'rights_id'], 'media_digital_release_version_right_idx');
            $table->index(['organization_id', 'scan_id']);
            $table->index(['organization_id', 'evidence_version_id'], 'media_digital_release_evidence_version_idx');
            $table->index(['organization_id', 'approved_by']);
            $table->index(['organization_id', 'withdrawn_by']);
            $table->foreign(['organization_id', 'item_id', 'version_id'], 'media_digital_release_item_version_fk')->references(['organization_id', 'item_id', 'id'])->on('media_versions')->restrictOnDelete();
            $table->foreign(['organization_id', 'version_id', 'rights_id'], 'media_digital_release_version_right_fk')->references(['organization_id', 'version_id', 'id'])->on('media_rights')->restrictOnDelete();
            $table->foreign(['organization_id', 'evidence_version_id'], 'media_digital_release_evidence_version_fk')->references(['organization_id', 'id'])->on('media_versions')->restrictOnDelete();
            $table->foreign(['organization_id', 'scan_id'])->references(['organization_id', 'id'])->on('media_scans')->restrictOnDelete();
            $table->foreign(['organization_id', 'approved_by'])->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
            $table->foreign(['organization_id', 'withdrawn_by'])->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE media_digital_releases ADD CONSTRAINT media_digital_release_withdrawal_check CHECK ((withdrawn_by IS NULL) = (withdrawn_at IS NULL) AND withdrawn_at >= approved_at)');
        }
        $this->usageView(true);
    }

    public function down(): void
    {
        $this->usageView(false);
        Schema::dropIfExists('media_digital_releases');
    }

    /** Preserve the original shared view's exact columns and sources, adding retained release usage. */
    private function usageView(bool $includeRelease): void
    {
        $postgres = DB::getDriverName() === 'pgsql';
        $cast = $postgres ? '::text' : '';
        $directPointers = [
            ['member_profiles', 'photo_id'], ['content_blocks', 'media_id'], ['resources', 'asset_id'],
            ['contracts', 'agreement_id'], ['deliverable_versions', 'file_id'], ['messages', 'attachment_id'],
            ['brand_profiles', 'logo_id'], ['brand_profiles', 'letterhead_id'], ['document_versions', 'output_id'],
            ['applications', 'cv_id'], ['employment_contracts', 'signed_copy_id'], ['onboarding_tasks', 'evidence_id'],
            ['payslips', 'pdf_id'], ['measurements', 'evidence_id'], ['goal_evidence', 'file_id'],
            ['review_decisions', 'evidence_id'], ['report_runs', 'file_id'],
        ];
        $unions = [];
        foreach ($directPointers as [$table, $column]) {
            $unions[] = "SELECT d.organization_id, a.id AS asset_id, v.item_id, v.id AS version_id, '{$table}'{$cast} AS source_type, d.id AS source_id, '{$column}'{$cast} AS slot FROM {$table} d JOIN assets a ON a.organization_id = d.organization_id AND a.id = d.{$column} LEFT JOIN media_versions v ON v.organization_id = a.organization_id AND v.asset_id = a.id";
        }
        $unions[] = 'SELECT m.organization_id, v.asset_id, v.item_id, v.id AS version_id, m.mediable_type AS source_type, m.mediable_id AS source_id, m.collection AS slot FROM media_attachments m JOIN media_versions v ON v.organization_id = m.organization_id AND v.id = m.version_id';
        if ($includeRelease) {
            $unions[] = "SELECT r.organization_id, v.asset_id, v.item_id, v.id AS version_id, 'digital_release'{$cast} AS source_type, r.id AS source_id, 'release'{$cast} AS slot FROM media_digital_releases r JOIN media_versions v ON v.organization_id = r.organization_id AND v.id = r.version_id";
            $unions[] = "SELECT r.organization_id, v.asset_id, v.item_id, v.id AS version_id, 'digital_release'{$cast} AS source_type, r.id AS source_id, 'rights_evidence'{$cast} AS slot FROM media_digital_releases r JOIN media_versions v ON v.organization_id = r.organization_id AND v.id = r.evidence_version_id";
        }
        if (! $postgres) {
            DB::statement('DROP VIEW IF EXISTS media_usage');
        }
        DB::statement(($postgres ? 'CREATE OR REPLACE VIEW' : 'CREATE VIEW').' media_usage AS '.implode(' UNION ALL ', $unions));
    }
};
