<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->types(",'learning_curriculum_translation','learning_curriculum_release'");
    }

    public function down(): void
    {
        if (DB::table('media_attachments')->whereIn('mediable_type', ['learning_curriculum_translation', 'learning_curriculum_release'])->exists()) {
            throw new RuntimeException('Learning media history exists; restore a reviewed backup before rollback.');
        }
        $this->types('');
    }

    private function types(string $extra): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE media_attachments DROP CONSTRAINT IF EXISTS media_attachments_type_check, ADD CONSTRAINT media_attachments_type_check CHECK (mediable_type IN ('content_block','resource','offer','campaign','membership','opportunity','proposal','contract','project','task','deliverable_version','message','ticket','document_version','application','employment_contract','onboarding_task','payslip','goal_evidence','measurement','invoice','voucher','report_run','page_version','site'{$extra}))");
        }
    }
};
