<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bilingual web copy of an offer with a draft and a published state, plus the
 * history of replaced publications (Offers & pricing screen).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offers', function (Blueprint $table): void {
            $table->jsonb('draft_content')->nullable();
            $table->jsonb('published_content')->nullable();
            $table->timestampTz('published_at')->nullable();
        });

        Schema::create('offer_publications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('offer_id');
            $table->jsonb('content');
            $table->foreignId('author_id')->nullable();
            $table->timestampTz('replaced_at');
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'offer_id']);
            $table->foreign(['organization_id', 'offer_id'])
                ->references(['organization_id', 'id'])
                ->on('offers')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('offer_publications');
        Schema::table('offers', function (Blueprint $table): void {
            $table->dropColumn(['draft_content', 'published_content', 'published_at']);
        });
    }
};
