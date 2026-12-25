<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hosted_checkout_readiness_leases', function (Blueprint $table): void {
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('reservation_id');
            $table->char('lease_digest', 64);
            $table->timestampTz('expires_at');
            $table->primary(['organization_id', 'reservation_id'], 'hcrl_slot_key');
            $table->foreign(['organization_id', 'reservation_id'], 'hcrl_reservation_fk')->references(['organization_id', 'id'])->on('hosted_checkout_reservations')->restrictOnDelete();
        });
        Schema::create('hosted_checkout_release_readiness', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('reservation_id');
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('order_line_id');
            // Opaque shared Media identity, independently revalidated through its neutral contract.
            $table->unsignedBigInteger('release_id');
            $table->unsignedBigInteger('version_id');
            $table->unsignedBigInteger('asset_id');
            $table->unsignedBigInteger('revision');
            $table->char('content_sha256', 64);
            $table->unsignedBigInteger('content_bytes');
            $table->char('metadata_digest', 64);
            $table->char('snapshot_digest', 64);
            $table->char('window_digest', 64);
            $table->timestampTz('verified_at');
            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'reservation_id', 'id'], 'hcrr_latest_idx');
            $table->foreign(['organization_id', 'reservation_id'], 'hcrr_reservation_fk')->references(['organization_id', 'id'])->on('hosted_checkout_reservations')->restrictOnDelete();
        });
        Schema::table('hosted_checkout_dispatch_preflights', function (Blueprint $table): void {
            $table->foreignId('release_readiness_id')->nullable();
            $table->index(['organization_id', 'release_readiness_id'], 'hcdp_release_readiness_idx');
            $table->foreign(['organization_id', 'release_readiness_id'], 'hcdp_release_readiness_fk')->references(['organization_id', 'id'])->on('hosted_checkout_release_readiness')->restrictOnDelete();
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE hosted_checkout_readiness_leases ADD CONSTRAINT hcrl_digest_check CHECK (lease_digest ~ '^[a-f0-9]{64}$')");
            DB::statement("ALTER TABLE hosted_checkout_release_readiness ADD CONSTRAINT hcrr_exact_check CHECK (order_id > 0 AND order_line_id > 0 AND release_id > 0 AND version_id > 0 AND asset_id > 0 AND revision > 0 AND content_bytes > 0 AND content_sha256 ~ '^[a-f0-9]{64}$' AND metadata_digest ~ '^[a-f0-9]{64}$' AND snapshot_digest ~ '^[a-f0-9]{64}$' AND window_digest ~ '^[a-f0-9]{64}$')");
        }
    }

    public function down(): void
    {
        if (DB::table('hosted_checkout_release_readiness')->exists() || DB::table('hosted_checkout_readiness_leases')->exists()) {
            throw new RuntimeException('Checkout release readiness history and in-progress reads must be retained.');
        }
        Schema::table('hosted_checkout_dispatch_preflights', function (Blueprint $table): void {
            $table->dropForeign('hcdp_release_readiness_fk');
            $table->dropIndex('hcdp_release_readiness_idx');
            $table->dropColumn('release_readiness_id');
        });
        Schema::dropIfExists('hosted_checkout_release_readiness');
        Schema::dropIfExists('hosted_checkout_readiness_leases');
    }
};
