<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('learning_attempt_evidence', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('attempt_id');
            $table->string('question_key', 48);
            $table->ulid('public_key')->unique();
            $table->string('name', 160);
            $table->string('mime', 50);
            $table->unsignedBigInteger('bytes');
            $table->string('checksum', 64);
            $table->string('storage_key', 220);
            $table->timestampsTz();
            $table->index(['organization_id', 'attempt_id', 'question_key']);
            $table->foreign(['organization_id', 'attempt_id'], 'learning_evidence_attempt_fk')->references(['organization_id', 'id'])->on('learning_attempts')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('learning_attempt_evidence')->exists()) {
            throw new RuntimeException('Assessment evidence exists; restore a reviewed backup before rollback.');
        }
        Schema::dropIfExists('learning_attempt_evidence');
    }
};
