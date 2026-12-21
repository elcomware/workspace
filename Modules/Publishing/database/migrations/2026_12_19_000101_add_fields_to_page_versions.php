<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Editorial fields of a revision that are not blocks: body text, cover image,
 * icon, related service, portfolio category and homepage hero options. Edited
 * by the website CMS; the page builder keeps using content_blocks.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('page_versions', function (Blueprint $table): void {
            $table->jsonb('fields')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('page_versions', function (Blueprint $table): void {
            $table->dropColumn('fields');
        });
    }
};
