<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('phase_gates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id');
            $table->foreignId('project_id');
            $table->foreignId('phase_id');
            $table->foreign(['organization_id', 'project_id', 'phase_id'])->references(['organization_id', 'project_id', 'id'])->on('project_phases');
            $table->integer('revision');
            $table->unique(['phase_id', 'revision']);
            $table->string('name');
            $table->date('starts');
            $table->date('ends');
            $table->integer('position');
            $table->json('items');
            $table->json('checks');
            $table->boolean('shared')->default(false);
            $table->boolean('approval')->default(false);
            $table->foreignId('change_id')->nullable()->constrained('change_requests');
            $table->foreignId('author_id')->constrained('memberships');
            $table->timestampTz('created_at')->useCurrent();
            $table->string('decision')->nullable();
            $table->text('conditions')->nullable();
            $table->string('response')->nullable();
            $table->text('comment')->nullable();
            $table->foreignId('client_id')->nullable()->constrained('users');
            $table->timestampTz('responded_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('phase_gates');
    }
};
