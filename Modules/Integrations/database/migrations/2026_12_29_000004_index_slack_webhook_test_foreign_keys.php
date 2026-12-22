<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('slack_webhook_tests', function (Blueprint $table): void {
            $table->index(['organization_id', 'actor_id'], 'slack_tests_org_actor_idx');
            $table->index(['organization_id', 'connection_id'], 'slack_tests_org_connection_idx');
        });
    }

    public function down(): void
    {
        Schema::table('slack_webhook_tests', function (Blueprint $table): void {
            $table->dropIndex('slack_tests_org_actor_idx');
            $table->dropIndex('slack_tests_org_connection_idx');
        });
    }
};
