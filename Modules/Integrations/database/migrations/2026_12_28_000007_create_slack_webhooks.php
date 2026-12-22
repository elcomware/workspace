<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('slack_webhook_connections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->unique()->constrained()->restrictOnDelete();
            $table->text('webhook_url')->nullable();
            $table->string('destination', 100);
            $table->unsignedInteger('generation');
            $table->timestampsTz();
            $table->unique(['organization_id', 'id']);
        });
        Schema::create('slack_webhook_tests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('connection_id');
            $table->foreignId('actor_id');
            $table->unsignedInteger('generation');
            $table->uuid('attempt');
            $table->string('state', 24);
            $table->timestampsTz();
            $table->unique(['organization_id', 'attempt']);
            $table->foreign(['organization_id', 'connection_id'])->references(['organization_id', 'id'])->on('slack_webhook_connections')->restrictOnDelete();
            $table->foreign(['organization_id', 'actor_id'])->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('slack_webhook_tests');
        Schema::dropIfExists('slack_webhook_connections');
    }
};
