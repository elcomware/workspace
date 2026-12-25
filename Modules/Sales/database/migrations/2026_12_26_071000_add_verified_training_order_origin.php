<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }
        DB::statement('ALTER TABLE sales_order_lines DROP CONSTRAINT sales_order_line_delivery_check');
        DB::statement('ALTER TABLE sales_orders DROP CONSTRAINT sales_orders_acceptance_check');
        DB::statement(<<<'SQL'
ALTER TABLE sales_orders ADD CONSTRAINT sales_orders_acceptance_check CHECK (
    (origin = 'fixed_request' AND requested_by IS NOT NULL AND commerce_buyer_id IS NULL
        AND buyer_email_fingerprint IS NULL
        AND ((status = 'accepted') = (accepted_by IS NOT NULL AND accepted_at IS NOT NULL AND buyer_accepted_on IS NOT NULL AND acceptance_reference IS NOT NULL)))
    OR
    (origin IN ('digital','training') AND status = 'accepted' AND revision = 1 AND total > 0
        AND commerce_buyer_id IS NOT NULL AND buyer_email_fingerprint IS NOT NULL
        AND buyer_email_fingerprint ~ '^v[0-9]+:[0-9a-f]{64}$'
        AND requested_by IS NULL AND confirmed_by IS NULL AND confirmed_at IS NULL
        AND accepted_by IS NULL AND accepted_at IS NOT NULL AND buyer_accepted_on IS NOT NULL
        AND acceptance_reference IS NOT NULL AND acceptance_reference = request_id::text
        AND cancelled_by IS NULL AND cancelled_at IS NULL AND cancellation_reason IS NULL)
)
SQL);
        DB::statement("ALTER TABLE sales_order_lines ADD CONSTRAINT sales_order_line_delivery_check CHECK ((origin IN ('fixed_request','training') AND fulfilment = 'service' AND digital_delivery IS NULL) OR (origin = 'digital' AND fulfilment IN ('software','template','premium','generation') AND digital_delivery IS NOT NULL AND jsonb_typeof(digital_delivery) = 'object'))");
    }

    public function down(): void
    {
        if (DB::table('sales_orders')->where('origin', 'training')->exists()) {
            throw new RuntimeException('Verified training orders must be preserved.');
        }
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }
        DB::statement('ALTER TABLE sales_order_lines DROP CONSTRAINT sales_order_line_delivery_check');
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
};
