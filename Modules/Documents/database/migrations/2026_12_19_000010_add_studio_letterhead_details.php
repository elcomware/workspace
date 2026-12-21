<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Letterheads carry their own stationery: sender block, layout, logo and default uses.
        Schema::table('brand_profiles', function (Blueprint $table): void {
            $table->string('organisation', 180)->default('');
            $table->text('address')->default('');
            $table->string('contact', 500)->default('');
            $table->string('layout', 16)->default('Classic');
            $table->text('logo')->default('');
            $table->jsonb('uses')->nullable();
        });

        // Team templates may use one of the built-in letterheads, which have no row.
        Schema::table('templates', function (Blueprint $table): void {
            $table->foreignId('brand_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('brand_profiles', function (Blueprint $table): void {
            $table->dropColumn(['organisation', 'address', 'contact', 'layout', 'logo', 'uses']);
        });
    }
};
