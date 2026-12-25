<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sales_order_lines') || ! Schema::hasTable('commerce_entitlement_grants')) {
            return;
        }
        Schema::create('document_signature_payloads', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('line_id');
            $table->foreignId('buyer_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('payload_id');
            $table->string('template_version', 100);
            $table->string('review_reference', 100);
            $table->char('payload_digest', 64);
            $table->char('snapshot_digest', 64);
            $table->text('private_fields')->nullable();
            $table->timestampTz('prepared_at', 6);
            $table->timestampTz('expires_at', 6);
            $table->timestampTz('purged_at', 6)->nullable();
            $table->unique(['organization_id', 'payload_id'], 'signature_payload_identity');
            $table->index(['organization_id', 'order_id', 'line_id'], 'signature_payload_order');
            $table->index('buyer_user_id');
            $table->index(['expires_at', 'id'], 'signature_payload_retention');
            $table->foreign(['organization_id', 'order_id', 'line_id'], 'signature_payload_line_fk')
                ->references(['organization_id', 'sales_order_id', 'id'])->on('sales_order_lines')->restrictOnDelete();
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE document_signature_payloads ADD CONSTRAINT signature_payload_retention_check CHECK (expires_at > prepared_at AND payload_digest ~ '^[a-f0-9]{64}$' AND snapshot_digest ~ '^[a-f0-9]{64}$' AND ((private_fields IS NULL) = (purged_at IS NOT NULL)))");
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('document_signature_payloads') && DB::table('document_signature_payloads')->exists()) {
            throw new RuntimeException('Retained signature payload history prevents schema rollback.');
        }
        Schema::dropIfExists('document_signature_payloads');
    }
};
