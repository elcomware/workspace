<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commerce_guest_challenges', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->uuid('review_id');
            $table->uuid('challenge_id')->unique();
            $table->string('email_fingerprint', 80);
            $table->text('email_destination')->nullable(); // encrypted transient delivery only
            $table->char('token_hash', 64)->unique();
            $table->string('offer_code', 80);
            $table->char('currency', 3);
            $table->char('snapshot_digest', 64);
            $table->string('locale', 8);
            $table->timestampTz('issued_at');
            $table->timestampTz('expires_at');
            $table->timestampTz('superseded_at')->nullable();
            $table->timestampTz('verified_at')->nullable();
            $table->char('session_hash', 64)->nullable()->unique();
            $table->timestampTz('session_expires_at')->nullable();
            $table->timestampsTz();
            $table->index(['organization_id', 'review_id']);
            $table->index(['organization_id', 'email_fingerprint']);
        });
        DB::statement('CREATE UNIQUE INDEX commerce_guest_current_review ON commerce_guest_challenges (organization_id, review_id) WHERE verified_at IS NULL AND superseded_at IS NULL');
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE commerce_guest_challenges ADD CONSTRAINT commerce_guest_lifecycle_check CHECK (expires_at > issued_at AND expires_at <= issued_at + interval '30 minutes' AND locale IN ('en','fr') AND NOT (superseded_at IS NOT NULL AND verified_at IS NOT NULL) AND (superseded_at IS NULL OR (superseded_at >= issued_at AND email_destination IS NULL)) AND ((verified_at IS NULL) = (session_hash IS NULL)) AND ((verified_at IS NULL) = (session_expires_at IS NULL)) AND (verified_at IS NULL OR (verified_at >= issued_at AND verified_at < expires_at AND session_expires_at > verified_at AND session_expires_at <= verified_at + interval '15 minutes')))");
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('commerce_guest_challenges') && DB::table('commerce_guest_challenges')->exists()) {
            throw new RuntimeException('Retained guest proof history prevents schema rollback.');
        }
        Schema::dropIfExists('commerce_guest_challenges');
    }
};
