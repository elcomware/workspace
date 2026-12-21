<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('enquiries', function (Blueprint $table): void {
            $table->string('email', 254)->nullable()->change();
            $table->string('organisation', 160)->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('channel', 16)->default('email');
            $table->foreignId('owner_id')->nullable();
            $table->string('next_action', 220)->nullable();
            $table->date('follow_up_on')->nullable();
            $table->jsonb('brief')->nullable();

            $table->index(['organization_id', 'owner_id']);
        });

        Schema::table('opportunities', function (Blueprint $table): void {
            $table->jsonb('brief')->nullable();
        });

        Schema::table('proposals', function (Blueprint $table): void {
            $table->string('title', 250)->nullable();
        });

        Schema::create('sales_activities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('enquiry_id')->nullable();
            $table->foreignId('opportunity_id')->nullable();
            $table->foreignId('author_id')->nullable();
            $table->string('author_name', 160);
            $table->string('kind', 24);
            $table->text('body');
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'enquiry_id']);
            $table->index(['organization_id', 'opportunity_id']);
            $table->foreign(['organization_id', 'enquiry_id'])
                ->references(['organization_id', 'id'])
                ->on('enquiries')
                ->cascadeOnDelete();
            $table->foreign(['organization_id', 'opportunity_id'])
                ->references(['organization_id', 'id'])
                ->on('opportunities')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_activities');

        Schema::table('proposals', function (Blueprint $table): void {
            $table->dropColumn('title');
        });

        Schema::table('opportunities', function (Blueprint $table): void {
            $table->dropColumn('brief');
        });

        Schema::table('enquiries', function (Blueprint $table): void {
            $table->dropIndex(['organization_id', 'owner_id']);
            $table->dropColumn(['organisation', 'phone', 'channel', 'owner_id', 'next_action', 'follow_up_on', 'brief']);
        });
    }
};
