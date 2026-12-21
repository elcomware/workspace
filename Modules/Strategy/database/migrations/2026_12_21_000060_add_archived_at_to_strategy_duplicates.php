<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('objectives', 'archived_at')) {
            Schema::table('objectives', function (Blueprint $table): void {
                $table->timestamp('archived_at')->nullable()->index();
            });
        }

        if (! Schema::hasColumn('stakeholders', 'archived_at')) {
            Schema::table('stakeholders', function (Blueprint $table): void {
                $table->timestamp('archived_at')->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('objectives', 'archived_at')) {
            Schema::table('objectives', function (Blueprint $table): void {
                $table->dropIndex(['archived_at']);
                $table->dropColumn('archived_at');
            });
        }

        if (Schema::hasColumn('stakeholders', 'archived_at')) {
            Schema::table('stakeholders', function (Blueprint $table): void {
                $table->dropIndex(['archived_at']);
                $table->dropColumn('archived_at');
            });
        }
    }
};
