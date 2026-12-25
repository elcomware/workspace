<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE commerce_guest_challenges DROP CONSTRAINT commerce_guest_lifecycle_check');
        }
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('DROP INDEX commerce_guest_current_review');
        }
        Schema::table('commerce_guest_challenges', function (Blueprint $table): void {
            $table->char('token_hash', 64)->nullable()->change();
            $table->timestampTz('registration_resolved_at')->nullable();
            $table->string('registration_outcome', 24)->nullable();
            $table->foreignId('registered_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('account_consent_version', 80)->nullable();
            $table->timestampTz('sensitive_cleared_at')->nullable();
        });
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS commerce_guest_current_review ON commerce_guest_challenges (organization_id, review_id) WHERE verified_at IS NULL AND superseded_at IS NULL');
        }
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE commerce_guest_challenges ADD CONSTRAINT commerce_guest_lifecycle_check CHECK (expires_at > issued_at AND expires_at <= issued_at + interval '30 minutes' AND locale IN ('en','fr') AND NOT (superseded_at IS NOT NULL AND verified_at IS NOT NULL) AND (superseded_at IS NULL OR (superseded_at >= issued_at AND email_destination IS NULL)) AND ((verified_at IS NULL) = (session_expires_at IS NULL)) AND (verified_at IS NULL OR (verified_at >= issued_at AND verified_at < expires_at AND session_expires_at > verified_at AND session_expires_at <= verified_at + interval '15 minutes')) AND (session_hash IS NULL OR verified_at IS NOT NULL) AND (sensitive_cleared_at IS NULL OR (email_destination IS NULL AND token_hash IS NULL AND session_hash IS NULL)) AND ((registration_resolved_at IS NULL) = (registration_outcome IS NULL)) AND ((registration_resolved_at IS NULL) = (account_consent_version IS NULL)) AND (registration_resolved_at IS NULL OR (verified_at IS NOT NULL AND registration_resolved_at >= verified_at AND registration_resolved_at < session_expires_at AND sensitive_cleared_at IS NOT NULL AND registration_outcome IN ('created','sign_in_required'))) AND (registered_user_id IS NULL OR registration_outcome = 'created'))");
        }
    }

    public function down(): void
    {
        if (DB::table('commerce_guest_challenges')->exists()) {
            throw new RuntimeException('Retained guest proof history prevents schema rollback.');
        }
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE commerce_guest_challenges DROP CONSTRAINT commerce_guest_lifecycle_check');
        }
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('DROP INDEX commerce_guest_current_review');
        }
        Schema::table('commerce_guest_challenges', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('registered_user_id');
            $table->dropColumn(['registration_resolved_at', 'registration_outcome', 'account_consent_version', 'sensitive_cleared_at']);
            $table->char('token_hash', 64)->nullable(false)->change();
        });
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS commerce_guest_current_review ON commerce_guest_challenges (organization_id, review_id) WHERE verified_at IS NULL AND superseded_at IS NULL');
        }
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE commerce_guest_challenges ADD CONSTRAINT commerce_guest_lifecycle_check CHECK (expires_at > issued_at AND expires_at <= issued_at + interval '30 minutes' AND locale IN ('en','fr') AND NOT (superseded_at IS NOT NULL AND verified_at IS NOT NULL) AND (superseded_at IS NULL OR (superseded_at >= issued_at AND email_destination IS NULL)) AND ((verified_at IS NULL) = (session_hash IS NULL)) AND ((verified_at IS NULL) = (session_expires_at IS NULL)) AND (verified_at IS NULL OR (verified_at >= issued_at AND verified_at < expires_at AND session_expires_at > verified_at AND session_expires_at <= verified_at + interval '15 minutes')))");
        }
    }
};
