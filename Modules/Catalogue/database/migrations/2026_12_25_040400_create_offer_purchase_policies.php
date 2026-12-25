<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offers', function (Blueprint $table): void {
            $table->uuid('purchase_publication_token')->nullable();
        });

        Schema::create('offer_purchase_policies', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('offer_id');
            $table->unsignedBigInteger('actor_id');
            $table->unsignedBigInteger('draft_id')->nullable();
            $table->string('status', 16);
            $table->string('mode', 24);
            $table->string('fulfilment', 24);
            $table->string('publication_hash', 64)->nullable();
            $table->jsonb('terms');
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();
            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'offer_id', 'id']);
            $table->unique(['organization_id', 'offer_id', 'draft_id']);
            $table->index(['organization_id', 'offer_id', 'status', 'id']);
            $table->index(['organization_id', 'actor_id']);
            $table->foreign(['organization_id', 'offer_id'])->references(['organization_id', 'id'])->on('offers')->restrictOnDelete();
            $table->foreign(['organization_id', 'actor_id'])->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
            $table->foreign(['organization_id', 'offer_id', 'draft_id'])->references(['organization_id', 'offer_id', 'id'])->on('offer_purchase_policies')->restrictOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE offer_purchase_policies ADD CONSTRAINT offer_purchase_policies_status_check CHECK (status IN ('draft', 'approved') AND ((status = 'draft' AND draft_id IS NULL) OR (status = 'approved' AND draft_id IS NOT NULL)))");
            DB::statement("ALTER TABLE offer_purchase_policies ADD CONSTRAINT offer_purchase_policies_mode_check CHECK (mode IN ('enquiry','fixed_request','digital') AND fulfilment IN ('service','software','premium','template','generation'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('offer_purchase_policies');
        Schema::table('offers', fn (Blueprint $table) => $table->dropColumn('purchase_publication_token'));
    }
};
