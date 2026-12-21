<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('locations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('name', 160);
            $table->char('country', 2);
            $table->string('city', 100);
            $table->string('address', 300)->nullable();
            $table->string('timezone', 64);
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
        });

        Schema::create('units', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('parent_id')->nullable();
            $table->foreignId('location_id')->nullable();
            $table->string('code', 24);
            $table->string('name', 140);
            $table->foreignId('lead_id')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'code']);
            $table->index(['organization_id', 'parent_id']);
            $table->index(['organization_id', 'location_id']);
            $table->index(['organization_id', 'lead_id']);
            $table->foreign(['organization_id', 'parent_id'])
                ->references(['organization_id', 'id'])
                ->on('units')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'location_id'])
                ->references(['organization_id', 'id'])
                ->on('locations')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'lead_id'])
                ->references(['organization_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
        });

        Schema::create('teams', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_id');
            $table->string('name', 120);
            $table->foreignId('lead_id')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'unit_id', 'name']);
            $table->index(['organization_id', 'lead_id']);
            $table->foreign(['organization_id', 'unit_id'])
                ->references(['organization_id', 'id'])
                ->on('units')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'lead_id'])
                ->references(['organization_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
        });

        Schema::create('team_members', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('team_id');
            $table->foreignId('member_id');
            $table->date('starts');
            $table->date('ends')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'team_id', 'member_id', 'starts']);
            $table->index(['organization_id', 'member_id']);
            $table->foreign(['organization_id', 'team_id'])
                ->references(['organization_id', 'id'])
                ->on('teams')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'member_id'])
                ->references(['organization_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
        });

        Schema::create('roles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('code', 60);
            $table->string('title', 120);
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'code']);
        });

        Schema::create('permissions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('code', 96);
            $table->string('description', 240);
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'code']);
        });

        Schema::create('role_permissions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('role_id');
            $table->foreignId('permission_id');
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'role_id', 'permission_id']);
            $table->index(['organization_id', 'permission_id']);
            $table->foreign(['organization_id', 'role_id'])
                ->references(['organization_id', 'id'])
                ->on('roles')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'permission_id'])
                ->references(['organization_id', 'id'])
                ->on('permissions')
                ->restrictOnDelete();
        });

        Schema::create('role_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('member_id');
            $table->foreignId('role_id');
            $table->foreignId('unit_id')->nullable();
            $table->foreignId('granted_by');
            $table->timestampTz('starts');
            $table->timestampTz('ends')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'member_id', 'role_id', 'starts']);
            $table->index(['organization_id', 'role_id']);
            $table->index(['organization_id', 'unit_id']);
            $table->index(['organization_id', 'granted_by']);
            $table->foreign(['organization_id', 'member_id'])
                ->references(['organization_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'role_id'])
                ->references(['organization_id', 'id'])
                ->on('roles')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'unit_id'])
                ->references(['organization_id', 'id'])
                ->on('units')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'granted_by'])
                ->references(['organization_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
        });

        Schema::create('invitations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('email', 254);
            $table->foreignId('role_id');
            $table->char('token_hash', 64);
            $table->timestampTz('expires_at');
            $table->timestampTz('accepted_at')->nullable();
            $table->foreignId('invited_by');
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'token_hash']);
            $table->index(['organization_id', 'role_id']);
            $table->index(['organization_id', 'invited_by']);
            $table->foreign(['organization_id', 'role_id'])
                ->references(['organization_id', 'id'])
                ->on('roles')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'invited_by'])
                ->references(['organization_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
        });

        Schema::create('member_profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('member_id');
            $table->foreignId('photo_id')->nullable();
            $table->string('display_name', 120);
            $table->string('phone', 32)->nullable();
            $table->string('bio', 1000)->nullable();
            $table->string('theme', 12);
            $table->jsonb('notify');
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'member_id']);
            $table->index(['organization_id', 'photo_id']);
            $table->foreign(['organization_id', 'member_id'])
                ->references(['organization_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'photo_id'])
                ->references(['organization_id', 'id'])
                ->on('assets')
                ->restrictOnDelete();
        });

        Schema::create('audit_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->nullable();
            $table->string('action', 80);
            $table->string('entity', 80);
            $table->bigInteger('record_id')->nullable();
            $table->uuid('request_id');
            $table->timestampTz('occurred_at');
            $table->jsonb('changes')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'actor_id']);
            $table->foreign(['organization_id', 'actor_id'])
                ->references(['organization_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
        });

        Schema::create('approval_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('subject', 180);
            $table->foreignId('requested_by');
            $table->timestampTz('requested_at');
            $table->string('status', 24);
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'requested_by']);
            $table->foreign(['organization_id', 'requested_by'])
                ->references(['organization_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
        });

        Schema::create('approval_steps', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('request_id');
            $table->integer('sequence');
            $table->foreignId('approver_id');
            $table->string('decision', 24);
            $table->string('reason', 1000)->nullable();
            $table->timestampTz('decided_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'request_id', 'sequence', 'approver_id']);
            $table->index(['organization_id', 'approver_id']);
            $table->foreign(['organization_id', 'request_id'])
                ->references(['organization_id', 'id'])
                ->on('approval_requests')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'approver_id'])
                ->references(['organization_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE units ADD CONSTRAINT units_parent_not_self_check CHECK (parent_id <> id)');
            DB::statement('ALTER TABLE team_members ADD CONSTRAINT team_members_dates_check CHECK (ends >= starts)');
            DB::statement('ALTER TABLE role_assignments ADD CONSTRAINT role_assignments_dates_check CHECK (ends >= starts)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_steps');
        Schema::dropIfExists('approval_requests');
        Schema::dropIfExists('audit_events');
        Schema::dropIfExists('member_profiles');
        Schema::dropIfExists('invitations');
        Schema::dropIfExists('role_assignments');
        Schema::dropIfExists('role_permissions');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('team_members');
        Schema::dropIfExists('teams');
        Schema::dropIfExists('units');
        Schema::dropIfExists('locations');
    }
};
