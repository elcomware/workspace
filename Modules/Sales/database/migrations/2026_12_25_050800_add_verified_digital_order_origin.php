<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_commerce_buyers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('account_id');
            $table->unsignedBigInteger('contact_id');
            $table->timestampsTz();
            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'user_id']);
            $table->unique(['organization_id', 'account_id']);
            $table->unique(['organization_id', 'account_id', 'id'], 'commerce_buyer_account_identity');
            $table->index('user_id');
            $table->index(['organization_id', 'account_id', 'contact_id'], 'commerce_buyer_contact_index');
            $table->foreign(['organization_id', 'account_id'])->references(['organization_id', 'id'])->on('accounts')->restrictOnDelete();
            $table->foreign(['organization_id', 'account_id', 'contact_id'], 'commerce_buyer_contact_fk')
                ->references(['organization_id', 'account_id', 'id'])->on('contacts')->restrictOnDelete();
        });
        Schema::table('sales_orders', function (Blueprint $table): void {
            $table->string('origin', 24)->default('fixed_request');
            $table->unsignedBigInteger('requested_by')->nullable()->change();
            $table->unsignedBigInteger('commerce_buyer_id')->nullable();
            $table->string('buyer_email_fingerprint', 80)->nullable();
            $table->index(['organization_id', 'account_id', 'commerce_buyer_id'], 'sales_order_commerce_buyer_index');
            $table->foreign(['organization_id', 'account_id', 'commerce_buyer_id'], 'sales_order_commerce_buyer_fk')
                ->references(['organization_id', 'account_id', 'id'])->on('sales_commerce_buyers')->restrictOnDelete();
            $table->unique(['organization_id', 'id', 'origin'], 'sales_order_origin_identity');
        });
        Schema::table('sales_order_lines', function (Blueprint $table): void {
            $table->string('origin', 24)->default('fixed_request');
            $table->jsonb('digital_delivery')->nullable();
            $table->index(['organization_id', 'sales_order_id', 'origin'], 'sales_order_line_origin_index');
            $table->foreign(['organization_id', 'sales_order_id', 'origin'], 'sales_order_line_origin_fk')
                ->references(['organization_id', 'id', 'origin'])->on('sales_orders')->restrictOnDelete();
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE sales_orders DROP CONSTRAINT sales_orders_acceptance_check');
            DB::statement(<<<'SQL'
ALTER TABLE sales_orders ADD CONSTRAINT sales_orders_acceptance_check CHECK (
    (origin = 'fixed_request' AND requested_by IS NOT NULL AND commerce_buyer_id IS NULL
        AND buyer_email_fingerprint IS NULL
        AND ((status = 'accepted') = (accepted_by IS NOT NULL AND accepted_at IS NOT NULL AND buyer_accepted_on IS NOT NULL AND acceptance_reference IS NOT NULL)))
    OR
    (origin = 'digital' AND status = 'accepted' AND revision = 1 AND total > 0
        AND commerce_buyer_id IS NOT NULL AND buyer_email_fingerprint IS NOT NULL
        AND buyer_email_fingerprint ~ '^v[0-9]+:[0-9a-f]{64}$'
        AND requested_by IS NULL AND confirmed_by IS NULL AND confirmed_at IS NULL
        AND accepted_by IS NULL AND accepted_at IS NOT NULL AND buyer_accepted_on IS NOT NULL
        AND acceptance_reference IS NOT NULL AND acceptance_reference = request_id::text
        AND cancelled_by IS NULL AND cancelled_at IS NULL AND cancellation_reason IS NULL)
)
SQL);
            DB::statement("ALTER TABLE sales_order_lines ADD CONSTRAINT sales_order_line_delivery_check CHECK ((origin = 'fixed_request' AND fulfilment = 'service' AND digital_delivery IS NULL) OR (origin = 'digital' AND fulfilment IN ('software','template','premium','generation') AND digital_delivery IS NOT NULL AND jsonb_typeof(digital_delivery) = 'object'))");
        }
    }

    public function down(): void
    {
        if (DB::table('sales_orders')->where('origin', 'digital')->exists() || DB::table('sales_order_lines')->where('origin', 'digital')->exists()
            || DB::table('sales_commerce_buyers')->exists()) {
            throw new RuntimeException('Verified digital orders must be preserved; a downgrade requires commercial records review.');
        }
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE sales_order_lines DROP CONSTRAINT sales_order_line_delivery_check');
            DB::statement('ALTER TABLE sales_orders DROP CONSTRAINT sales_orders_acceptance_check');
        }
        Schema::table('sales_order_lines', function (Blueprint $table): void {
            $table->dropForeign('sales_order_line_origin_fk');
            $table->dropIndex('sales_order_line_origin_index');
            $table->dropColumn(['origin', 'digital_delivery']);
        });
        Schema::table('sales_orders', function (Blueprint $table): void {
            $table->dropForeign('sales_order_commerce_buyer_fk');
            $table->dropIndex('sales_order_commerce_buyer_index');
            $table->dropUnique('sales_order_origin_identity');
            $table->dropColumn(['origin', 'commerce_buyer_id', 'buyer_email_fingerprint']);
            $table->unsignedBigInteger('requested_by')->nullable(false)->change();
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE sales_orders ADD CONSTRAINT sales_orders_acceptance_check CHECK ((status = 'accepted') = (accepted_by IS NOT NULL AND accepted_at IS NOT NULL AND buyer_accepted_on IS NOT NULL AND acceptance_reference IS NOT NULL))");
        }
        Schema::dropIfExists('sales_commerce_buyers');
    }
};
