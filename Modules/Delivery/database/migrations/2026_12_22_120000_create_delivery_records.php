<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_records', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 40);
            $t->string('process', 10)->nullable();
            $t->string('title');
            $t->text('summary')->nullable();
            $t->string('status', 40);
            $t->boolean('shared')->default(false);
            $t->unsignedInteger('revision');
            $t->foreignId('change_id')->nullable()->constrained('change_requests');
            $t->json('data');
            $t->timestamps();
            $t->index(['project_id', 'kind']);
        });
        Schema::create('delivery_record_history', function (Blueprint $t) {
            $t->foreignId('record_id')->constrained('delivery_records')->cascadeOnDelete();
            $t->unsignedInteger('revision');
            $t->primary(['record_id', 'revision']);
            $t->string('actor');
            $t->timestamp('at');
            $t->json('snapshot');
        });
        Schema::create('delivery_templates', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->json('settings');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_templates');
        Schema::dropIfExists('delivery_record_history');
        Schema::dropIfExists('delivery_records');
    }
};
