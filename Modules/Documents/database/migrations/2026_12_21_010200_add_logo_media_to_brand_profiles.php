<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('brand_profiles', fn (Blueprint $t) => $t->json('logo_media')->nullable());
    }

    public function down(): void
    {
        Schema::table('brand_profiles', fn (Blueprint $t) => $t->dropColumn('logo_media'));
    }
};
