<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('portal_invitations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('project_id');
            $table->foreignId('contact_id');
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('invited_by');
            $table->string('email', 254);
            $table->char('token_hash', 64)->unique();
            $table->boolean('can_approve');
            $table->timestampTz('expires_at');
            $table->timestampTz('access_expires_at')->nullable();
            $table->timestampTz('accepted_at')->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampsTz();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'project_id', 'contact_id'], 'portal_invites_org_project_contact_idx');
            $table->index(['organization_id', 'contact_id'], 'portal_invites_org_contact_idx');
            $table->index(['organization_id', 'invited_by'], 'portal_invites_org_issuer_idx');
            $table->index(['user_id', 'organization_id', 'project_id'], 'portal_invites_user_org_project_idx');

            $table->foreign(['organization_id', 'project_id'], 'portal_invites_project_fk')->references(['organization_id', 'id'])->on('projects')->restrictOnDelete();
            $table->foreign(['organization_id', 'contact_id'], 'portal_invites_contact_fk')->references(['organization_id', 'id'])->on('contacts')->restrictOnDelete();
            $table->foreign(['organization_id', 'invited_by'], 'portal_invites_issuer_fk')->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('portal_invitations');
    }
};
