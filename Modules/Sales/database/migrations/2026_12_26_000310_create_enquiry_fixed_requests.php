<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('enquiry_fixed_requests', function (Blueprint $table): void {
            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('enquiry_id');
            $table->json('snapshot');
            $table->string('language', 2);
            $table->timestampTz('created_at');
            $table->primary(['organization_id', 'enquiry_id']);
            $table->foreign(['organization_id', 'enquiry_id'])->references(['organization_id', 'id'])->on('enquiries')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('enquiry_fixed_requests')->exists()) {
            throw new RuntimeException('Reviewed public request history cannot be discarded by rollback.');
        }
        Schema::dropIfExists('enquiry_fixed_requests');
    }
};
