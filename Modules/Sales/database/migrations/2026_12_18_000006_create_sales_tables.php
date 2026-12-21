<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('name', 180);
            $table->string('kind', 32);
            $table->string('status', 32);
            $table->string('website', 512)->nullable();
            $table->char('country', 2)->nullable();
            $table->foreignId('owner_id')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'owner_id']);
            $table->foreign(['organization_id', 'owner_id'])
                ->references(['organization_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
        });

        Schema::create('contacts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('account_id');
            $table->string('name', 160);
            $table->string('email', 254)->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('job_title', 120)->nullable();
            $table->timestampTz('consent_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'account_id', 'id']);
            $table->index(['organization_id', 'account_id']);
            $table->foreign(['organization_id', 'account_id'])
                ->references(['organization_id', 'id'])
                ->on('accounts')
                ->restrictOnDelete();
        });

        Schema::create('enquiries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('site_id')->nullable();
            $table->foreignId('contact_id')->nullable();
            $table->foreignId('campaign_id')->nullable();
            $table->string('sender', 160);
            $table->string('email', 254);
            $table->text('needs');
            $table->timestampTz('received_at');
            $table->string('status', 24);
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'site_id']);
            $table->index(['organization_id', 'contact_id']);
            $table->index(['organization_id', 'campaign_id']);
            $table->foreign(['organization_id', 'site_id'])
                ->references(['organization_id', 'id'])
                ->on('sites')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'contact_id'])
                ->references(['organization_id', 'id'])
                ->on('contacts')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'campaign_id'])
                ->references(['organization_id', 'id'])
                ->on('campaigns')
                ->restrictOnDelete();
        });

        Schema::create('answers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('enquiry_id');
            $table->foreignId('question_id');
            $table->jsonb('response');
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'enquiry_id', 'question_id']);
            $table->index(['organization_id', 'question_id']);
            $table->foreign(['organization_id', 'enquiry_id'])
                ->references(['organization_id', 'id'])
                ->on('enquiries')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'question_id'])
                ->references(['organization_id', 'id'])
                ->on('questions')
                ->restrictOnDelete();
        });

        Schema::create('pipelines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('name', 100);
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'name']);
        });

        Schema::create('pipeline_stages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('pipeline_id');
            $table->string('name', 80);
            $table->integer('position');
            $table->decimal('probability', 7, 4);
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'pipeline_id', 'position']);
            $table->foreign(['organization_id', 'pipeline_id'])
                ->references(['organization_id', 'id'])
                ->on('pipelines')
                ->restrictOnDelete();
        });

        Schema::create('opportunities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('account_id');
            $table->foreignId('contact_id')->nullable();
            $table->foreignId('enquiry_id')->nullable();
            $table->foreignId('stage_id');
            $table->foreignId('owner_id');
            $table->string('title', 180);
            $table->text('needs');
            $table->text('outputs');
            $table->decimal('forecast', 20, 4);
            $table->char('currency', 3);
            $table->date('expected_close')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'enquiry_id']);
            $table->index(['organization_id', 'account_id']);
            $table->index(['organization_id', 'contact_id']);
            $table->index(['organization_id', 'stage_id']);
            $table->index(['organization_id', 'owner_id']);
            $table->index(['organization_id', 'owner_id', 'stage_id'], 'open_pipeline');

            $table->foreign(['organization_id', 'account_id'])
                ->references(['organization_id', 'id'])
                ->on('accounts')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'contact_id'], 'opportunities_contact_fk')
                ->references(['organization_id', 'id'])
                ->on('contacts')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'account_id', 'contact_id'], 'opportunities_contact_account_fk')
                ->references(['organization_id', 'account_id', 'id'])
                ->on('contacts')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'enquiry_id'])
                ->references(['organization_id', 'id'])
                ->on('enquiries')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'stage_id'])
                ->references(['organization_id', 'id'])
                ->on('pipeline_stages')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'owner_id'])
                ->references(['organization_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
        });

        Schema::create('stage_history', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('opportunity_id');
            $table->foreignId('stage_id');
            $table->foreignId('changed_by');
            $table->timestampTz('entered_at');
            $table->timestampTz('exited_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'opportunity_id']);
            $table->index(['organization_id', 'stage_id']);
            $table->index(['organization_id', 'changed_by']);
            $table->foreign(['organization_id', 'opportunity_id'])
                ->references(['organization_id', 'id'])
                ->on('opportunities')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'stage_id'])
                ->references(['organization_id', 'id'])
                ->on('pipeline_stages')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'changed_by'])
                ->references(['organization_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
        });

        Schema::create('follow_ups', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('opportunity_id');
            $table->foreignId('assigned_to');
            $table->timestampTz('due_at');
            $table->string('subject', 180);
            $table->text('outcome')->nullable();
            $table->timestampTz('completed_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'opportunity_id']);
            $table->index(['organization_id', 'assigned_to']);
            $table->foreign(['organization_id', 'opportunity_id'])
                ->references(['organization_id', 'id'])
                ->on('opportunities')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'assigned_to'])
                ->references(['organization_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
        });

        Schema::create('proposals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('opportunity_id');
            $table->string('reference', 48);
            $table->integer('revision');
            $table->char('currency', 3);
            $table->string('status', 24);
            $table->date('expires_on');
            $table->text('terms');
            $table->foreignId('approval_id')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'reference', 'revision']);
            $table->index(['organization_id', 'opportunity_id']);
            $table->index(['organization_id', 'approval_id']);
            $table->foreign(['organization_id', 'opportunity_id'])
                ->references(['organization_id', 'id'])
                ->on('opportunities')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'approval_id'])
                ->references(['organization_id', 'id'])
                ->on('approval_requests')
                ->restrictOnDelete();
        });

        Schema::create('proposal_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('proposal_id');
            $table->foreignId('offer_id')->nullable();
            $table->text('description');
            $table->decimal('quantity', 20, 6);
            $table->decimal('unit_price', 20, 4);
            $table->decimal('tax_rate', 7, 4);
            $table->integer('position');
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'proposal_id', 'position']);
            $table->index(['organization_id', 'offer_id']);
            $table->foreign(['organization_id', 'proposal_id'])
                ->references(['organization_id', 'id'])
                ->on('proposals')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'offer_id'])
                ->references(['organization_id', 'id'])
                ->on('offers')
                ->restrictOnDelete();
        });

        Schema::create('contracts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('account_id');
            $table->foreignId('proposal_id')->nullable();
            $table->string('reference', 60);
            $table->date('starts');
            $table->date('ends')->nullable();
            $table->timestampTz('signed_at')->nullable();
            $table->foreignId('agreement_id')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'account_id', 'id']);
            $table->unique(['organization_id', 'reference']);
            $table->unique(['organization_id', 'proposal_id']);
            $table->index(['organization_id', 'account_id']);
            $table->index(['organization_id', 'agreement_id']);
            $table->foreign(['organization_id', 'account_id'])
                ->references(['organization_id', 'id'])
                ->on('accounts')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'proposal_id'])
                ->references(['organization_id', 'id'])
                ->on('proposals')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'agreement_id'])
                ->references(['organization_id', 'id'])
                ->on('assets')
                ->restrictOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE pipeline_stages ADD CONSTRAINT pipeline_stages_probability_check CHECK (probability BETWEEN 0 AND 100)');
            DB::statement('ALTER TABLE proposal_lines ADD CONSTRAINT proposal_lines_quantity_check CHECK (quantity > 0)');
            DB::statement('ALTER TABLE proposal_lines ADD CONSTRAINT proposal_lines_tax_rate_check CHECK (tax_rate BETWEEN 0 AND 100)');
            DB::statement('ALTER TABLE contracts ADD CONSTRAINT contracts_dates_check CHECK (ends IS NULL OR ends >= starts)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('contracts');
        Schema::dropIfExists('proposal_lines');
        Schema::dropIfExists('proposals');
        Schema::dropIfExists('follow_ups');
        Schema::dropIfExists('stage_history');
        Schema::dropIfExists('opportunities');
        Schema::dropIfExists('pipeline_stages');
        Schema::dropIfExists('pipelines');
        Schema::dropIfExists('answers');
        Schema::dropIfExists('enquiries');
        Schema::dropIfExists('contacts');
        Schema::dropIfExists('accounts');
    }
};
