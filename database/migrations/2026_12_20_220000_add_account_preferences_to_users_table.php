<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            if (! Schema::hasColumn('users', 'location')) {
                $table->string('location', 120)->nullable()->after('timezone');
            }
            if (! Schema::hasColumn('users', 'phone')) {
                $table->string('phone', 40)->nullable()->after('location');
            }
            if (! Schema::hasColumn('users', 'bio')) {
                $table->text('bio')->nullable()->after('phone');
            }
            if (! Schema::hasColumn('users', 'time_format')) {
                $table->string('time_format', 4)->default('24')->after('bio');
            }
            if (! Schema::hasColumn('users', 'inbox_badge')) {
                $table->string('inbox_badge', 8)->default('on')->after('time_format');
            }
            if (! Schema::hasColumn('users', 'theme')) {
                $table->string('theme', 16)->default('light')->after('inbox_badge');
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            foreach (['location', 'phone', 'bio', 'time_format', 'inbox_badge', 'theme'] as $column) {
                if (Schema::hasColumn('users', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
