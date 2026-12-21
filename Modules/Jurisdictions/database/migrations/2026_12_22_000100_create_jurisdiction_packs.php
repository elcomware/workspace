<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('jurisdiction_packs', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('kind', 16);
            $table->string('parent_code', 32)->nullable();
            $table->string('name', 120);
            $table->char('country', 2)->nullable();
            $table->char('currency', 3)->nullable();
            $table->string('framework', 32);
            $table->string('status', 16);
            $table->text('source')->nullable();
            $table->string('verified_by', 160)->nullable();
            $table->timestampTz('verified_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->index('parent_code');
            $table->index('framework');
        });

        Schema::table('jurisdiction_packs', function (Blueprint $table): void {
            $table->foreign('parent_code')->references('code')->on('jurisdiction_packs')->restrictOnDelete();
        });

        Schema::create('jurisdiction_pack_accounts', function (Blueprint $table): void {
            $table->id();
            $table->string('pack_code', 32);
            $table->string('code', 16);
            $table->string('name_fr', 200);
            $table->string('name_en', 200)->nullable();
            $table->smallInteger('class');
            $table->string('category', 16);
            $table->string('normal_side', 8);
            $table->string('parent_code', 16)->nullable();
            $table->boolean('postable');
            $table->string('role', 48)->nullable();
            $table->string('section', 32)->nullable();
            $table->date('effective_from')->nullable();
            $table->date('effective_to')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['pack_code', 'code', 'effective_from']);
            $table->index('parent_code');
            $table->foreign('pack_code')->references('code')->on('jurisdiction_packs')->restrictOnDelete();
        });

        Schema::create('jurisdiction_tax_rates', function (Blueprint $table): void {
            $table->id();
            $table->string('pack_code', 32);
            $table->string('code', 32);
            $table->string('name', 120);
            $table->string('kind', 16);
            $table->decimal('rate', 7, 4)->nullable();
            $table->date('effective_from')->nullable();
            $table->date('effective_to')->nullable();
            $table->text('source')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['pack_code', 'code', 'effective_from']);
            $table->foreign('pack_code')->references('code')->on('jurisdiction_packs')->restrictOnDelete();
        });

        Schema::create('jurisdiction_filing_obligations', function (Blueprint $table): void {
            $table->id();
            $table->string('pack_code', 32);
            $table->string('code', 48);
            $table->string('name', 160);
            $table->string('authority', 120)->nullable();
            $table->string('frequency', 16);
            $table->string('due_rule', 160)->nullable();
            $table->text('source')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->index(['pack_code', 'code']);
            $table->foreign('pack_code')->references('code')->on('jurisdiction_packs')->restrictOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE jurisdiction_packs ADD CONSTRAINT jurisdiction_packs_kind_check CHECK (kind IN ('framework','zone','country'))");
            DB::statement("ALTER TABLE jurisdiction_packs ADD CONSTRAINT jurisdiction_packs_status_check CHECK (status IN ('needs_setup','draft','verified'))");
            DB::statement('ALTER TABLE jurisdiction_pack_accounts ADD CONSTRAINT jurisdiction_pack_accounts_class_check CHECK (class BETWEEN 1 AND 9)');
            DB::statement("ALTER TABLE jurisdiction_pack_accounts ADD CONSTRAINT jurisdiction_pack_accounts_category_check CHECK (category IN ('asset','liability','equity','income','expense'))");
            DB::statement("ALTER TABLE jurisdiction_pack_accounts ADD CONSTRAINT jurisdiction_pack_accounts_side_check CHECK (normal_side IN ('debit','credit'))");
            DB::statement('ALTER TABLE jurisdiction_pack_accounts ADD CONSTRAINT jurisdiction_pack_accounts_dates_check CHECK (effective_to IS NULL OR effective_from IS NULL OR effective_to >= effective_from)');
            DB::statement("ALTER TABLE jurisdiction_tax_rates ADD CONSTRAINT jurisdiction_tax_rates_kind_check CHECK (kind IN ('vat','withholding','income_tax','other'))");
            DB::statement('ALTER TABLE jurisdiction_tax_rates ADD CONSTRAINT jurisdiction_tax_rates_dates_check CHECK (effective_to IS NULL OR effective_from IS NULL OR effective_to >= effective_from)');
            DB::statement("ALTER TABLE jurisdiction_filing_obligations ADD CONSTRAINT jurisdiction_filing_obligations_frequency_check CHECK (frequency IN ('monthly','quarterly','yearly','event'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('jurisdiction_filing_obligations');
        Schema::dropIfExists('jurisdiction_tax_rates');
        Schema::dropIfExists('jurisdiction_pack_accounts');
        Schema::dropIfExists('jurisdiction_packs');
    }
};
