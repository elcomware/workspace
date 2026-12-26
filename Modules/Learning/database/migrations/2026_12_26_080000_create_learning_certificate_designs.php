<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('learning_certificate_designs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->string('label', 100);
            $table->string('palette', 20);
            $table->unsignedBigInteger('published_by');
            $table->timestampTz('published_at');
            $table->unique(['organization_id', 'version'], 'learning_certificate_design_version');
            $table->index(['organization_id', 'published_by']);
            $table->foreign(['organization_id', 'published_by'], 'learning_design_publisher_fk')->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE learning_certificate_designs ADD CONSTRAINT learning_certificate_design_check CHECK (version > 0 AND palette IN ('classic','teal','navy','plum') AND length(trim(label))>0)");
        }
    }

    public function down(): void
    {
        if (DB::table('learning_certificate_designs')->exists()) {
            throw new RuntimeException('Published certificate design history must be retained.');
        }
        Schema::dropIfExists('learning_certificate_designs');
    }
};
