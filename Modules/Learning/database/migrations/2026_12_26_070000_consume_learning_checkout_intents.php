<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('learning_checkout_intents', function (Blueprint $table): void {
            $table->unsignedBigInteger('consumed_order_id')->nullable();
            $table->unsignedBigInteger('release_id')->nullable();
            $table->unsignedBigInteger('course_node_id')->nullable();
            $table->timestampTz('consumed_at')->nullable();
            $table->unique(['organization_id', 'consumed_order_id'], 'learning_consent_order_unique');
            $table->index(['organization_id', 'release_id']);
            $table->index(['organization_id', 'course_node_id']);
            $table->foreign(['organization_id', 'release_id'], 'learning_consent_release_fk')->references(['organization_id', 'id'])->on('learning_curriculum_releases')->restrictOnDelete();
            $table->foreign(['organization_id', 'course_node_id'], 'learning_consent_course_fk')->references(['organization_id', 'id'])->on('learning_curriculum_nodes')->restrictOnDelete();
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE learning_checkout_intents ADD CONSTRAINT learning_consent_consumed_check CHECK ((consumed_order_id IS NULL AND consumed_at IS NULL AND release_id IS NULL AND course_node_id IS NULL) OR (consumed_order_id IS NOT NULL AND consumed_at IS NOT NULL AND release_id IS NOT NULL AND course_node_id IS NOT NULL AND accepted_at IS NOT NULL AND consumed_at >= accepted_at AND consumed_at < expires_at))');
        }
    }

    public function down(): void
    {
        if (DB::table('learning_checkout_intents')->whereNotNull('consumed_order_id')->exists()) {
            throw new RuntimeException('Accepted training consent history must be retained.');
        }
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE learning_checkout_intents DROP CONSTRAINT learning_consent_consumed_check');
        }
        Schema::table('learning_checkout_intents', function (Blueprint $table): void {
            $table->dropForeign('learning_consent_release_fk');
            $table->dropForeign('learning_consent_course_fk');
            $table->dropUnique('learning_consent_order_unique');
            $table->dropIndex(['organization_id', 'release_id']);
            $table->dropIndex(['organization_id', 'course_node_id']);
            $table->dropColumn(['consumed_order_id', 'consumed_at', 'release_id', 'course_node_id']);
        });
    }
};
