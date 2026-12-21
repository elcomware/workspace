<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('phase_gates', function (Blueprint $t) {
            $t->foreignId('decided_by')->nullable()->constrained('memberships');
            $t->timestampTz('decided_at')->nullable();
        });
        Schema::create('phase_gate_files', function (Blueprint $t) {
            $t->id();
            $t->foreignId('gate_id')->constrained('phase_gates');
            $t->string('item_key', 64);
            $t->foreignId('version_id')->nullable()->constrained('deliverable_versions');
            $t->string('title');
            $t->foreignId('attached_by')->constrained('memberships');
            $t->timestampTz('created_at')->useCurrent();
            $t->index(['gate_id', 'item_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('phase_gate_files');
        Schema::table('phase_gates', function (Blueprint $t) {
            $t->dropConstrainedForeignId('decided_by');
            $t->dropColumn('decided_at');
        });
    }
};
