<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('learning_facilitators', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('offering_id');
            $table->unsignedBigInteger('membership_id');
            $table->boolean('active')->default(true);
            $table->timestampsTz();
            $table->unique(['organization_id', 'offering_id', 'membership_id'], 'learning_facilitator_unique');
            $table->index(['organization_id', 'membership_id', 'active']);
            $table->foreign(['organization_id', 'offering_id'], 'learning_facilitator_offering_fk')->references(['organization_id', 'id'])->on('learning_offerings')->restrictOnDelete();
            $table->foreign(['organization_id', 'membership_id'], 'learning_facilitator_member_fk')->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('learning_facilitators')->exists()) {
            throw new RuntimeException('Facilitator assignment history exists; restore a reviewed backup before rollback.');
        }
        Schema::dropIfExists('learning_facilitators');
    }
};
