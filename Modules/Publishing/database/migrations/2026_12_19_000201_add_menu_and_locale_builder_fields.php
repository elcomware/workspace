<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Menu builder and locale builder (v11 office): menu items carry a stable key
 * shared by every language's copy of the same entry, a visitor description and a
 * hidden switch; the footer keeps its studio statement. Locales gain the
 * regional formatting the prototype edits (display name, numerals, calendar,
 * clock, first weekday, currency label/rate/decimals, fraction digits) and a
 * phrase dictionary of local wording. Each site keeps one shared, unpublished
 * draft of its menus and of its locale list; the relational rows stay the
 * published state the public site reads.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('menu_items', function (Blueprint $table): void {
            $table->string('key', 64)->nullable();
            $table->string('description', 160)->nullable();
            $table->boolean('hidden')->default(false);

            $table->index(['organization_id', 'menu_id', 'key']);
        });

        Schema::table('menus', function (Blueprint $table): void {
            $table->string('tagline', 200)->nullable();
        });

        Schema::table('locales', function (Blueprint $table): void {
            $table->string('label', 60)->nullable();
            $table->string('numbering_system', 16)->default('latn');
            $table->string('calendar', 32)->default('gregory');
            $table->string('date_style', 8)->default('long');
            $table->string('hour_cycle', 3)->default('h23');
            $table->smallInteger('first_day')->default(1);
            $table->boolean('grouping')->default(true);
            $table->smallInteger('min_fraction_digits')->default(0);
            $table->smallInteger('percent_digits')->default(1);
            $table->string('currency_display', 16)->default('symbol');
            $table->decimal('currency_rate', 24, 8)->default(1);
            $table->smallInteger('currency_digits')->default(0);
            $table->jsonb('dictionary')->default('{}');
        });

        Schema::table('sites', function (Blueprint $table): void {
            $table->jsonb('menu_draft')->nullable();
            $table->jsonb('locale_draft')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sites', function (Blueprint $table): void {
            $table->dropColumn(['menu_draft', 'locale_draft']);
        });

        Schema::table('locales', function (Blueprint $table): void {
            $table->dropColumn([
                'label', 'numbering_system', 'calendar', 'date_style', 'hour_cycle', 'first_day', 'grouping',
                'min_fraction_digits', 'percent_digits', 'currency_display', 'currency_rate', 'currency_digits', 'dictionary',
            ]);
        });

        Schema::table('menus', function (Blueprint $table): void {
            $table->dropColumn('tagline');
        });

        Schema::table('menu_items', function (Blueprint $table): void {
            $table->dropIndex(['organization_id', 'menu_id', 'key']);
            $table->dropColumn(['key', 'description', 'hidden']);
        });
    }
};
