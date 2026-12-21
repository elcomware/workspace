<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_client_posts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->foreignId('author_id')->constrained('memberships');
            $t->string('title');
            $t->text('summary');
            $t->text('body')->nullable();
            $t->json('versions');
            $t->timestampTz('publish_at');
            $t->timestampTz('seen_at')->nullable();
            $t->index(['project_id', 'publish_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_client_posts');
    }
};
