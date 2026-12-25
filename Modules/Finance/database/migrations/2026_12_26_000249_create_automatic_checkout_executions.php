<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('automatic_checkout_executions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('policy_id');
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('order_line_id');
            $table->foreignId('seller_id');
            $table->unsignedBigInteger('account_id');
            $table->foreignId('buyer_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->index('buyer_user_id');
            $table->char('policy_binding', 64);
            $table->char('snapshot_digest', 64);
            $table->char('binding', 64);
            $table->date('issue_date');
            $table->date('due_date');
            $table->char('locale', 2);
            $table->timestampTz('prepared_at');
            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'id', 'order_id'], 'ace_order_fk_key');
            $table->unique(['organization_id', 'id', 'seller_id'], 'ace_seller_fk_key');
            $table->unique(['organization_id', 'order_id'], 'ace_order_unique');
            foreach (['policy_id' => 'automatic_checkout_policies', 'seller_id' => 'legal_entities'] as $column => $target) {
                $table->index(['organization_id', $column], 'ace_'.$column.'_idx');
                $table->foreign(['organization_id', $column], 'ace_'.$column.'_fk')->references(['organization_id', 'id'])->on($target)->restrictOnDelete();
            }
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE automatic_checkout_executions ADD CONSTRAINT ace_fields_check CHECK (order_id > 0 AND order_line_id > 0 AND account_id > 0 AND locale IN ('en','fr') AND due_date >= issue_date AND binding ~ '^[0-9a-f]{64}$' AND policy_binding ~ '^[0-9a-f]{64}$' AND snapshot_digest ~ '^[0-9a-f]{64}$')");
        }
        foreach ($this->sources() as $name => [$actor, $scope, $target]) {
            Schema::table($name, function (Blueprint $table) use ($actor, $scope, $target): void {
                if ($actor !== 'posted_by' || $target !== 'seller_id') {
                    $table->foreignId($actor)->nullable()->change();
                }
                $table->foreignId('automatic_execution_id')->nullable();
                $table->unique(['organization_id', 'automatic_execution_id'], 'ace_'.$table->getTable().'_unique');
                $table->index(['organization_id', 'automatic_execution_id', $scope], 'ace_'.$table->getTable().'_idx');
                $table->foreign(['organization_id', 'automatic_execution_id', $scope], 'ace_'.$table->getTable().'_fk')
                    ->references(['organization_id', 'id', $target])->on('automatic_checkout_executions')->restrictOnDelete();
            });
            if (DB::getDriverName() === 'pgsql' && $name !== 'journal_entries') {
                DB::statement("ALTER TABLE $name ADD CONSTRAINT ace_".$name."_actor CHECK (($actor IS NOT NULL AND automatic_execution_id IS NULL) OR ($actor IS NULL AND automatic_execution_id IS NOT NULL))");
            }
        }
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE journal_entries DROP CONSTRAINT journal_entries_status_check');
            DB::statement("ALTER TABLE journal_entries ADD CONSTRAINT journal_entries_status_check CHECK (status IN ('draft','posted','void') AND (status <> 'posted' OR (posted_at IS NOT NULL AND ((posted_by IS NOT NULL AND provider_capture_posting_id IS NULL AND automatic_execution_id IS NULL) OR (posted_by IS NULL AND provider_capture_posting_id IS NOT NULL AND automatic_execution_id IS NULL) OR (posted_by IS NULL AND provider_capture_posting_id IS NULL AND automatic_execution_id IS NOT NULL)))) AND (provider_capture_posting_id IS NULL OR (status = 'posted' AND posted_by IS NULL AND reversal_of_id IS NULL AND automatic_execution_id IS NULL)) AND (automatic_execution_id IS NULL OR (status = 'posted' AND posted_by IS NULL AND provider_capture_posting_id IS NULL AND reversal_of_id IS NULL AND journal_code = 'VT')))");
        }
    }

    public function down(): void
    {
        if (DB::table('automatic_checkout_executions')->exists()) {
            throw new RuntimeException('Automatic checkout financial provenance must be retained.');
        }
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE journal_entries DROP CONSTRAINT journal_entries_status_check');
            DB::statement("ALTER TABLE journal_entries ADD CONSTRAINT journal_entries_status_check CHECK (status IN ('draft','posted','void') AND (status <> 'posted' OR (posted_at IS NOT NULL AND ((posted_by IS NOT NULL AND provider_capture_posting_id IS NULL) OR (posted_by IS NULL AND provider_capture_posting_id IS NOT NULL)))) AND (provider_capture_posting_id IS NULL OR (status = 'posted' AND posted_by IS NULL AND reversal_of_id IS NULL)))");
        }
        foreach ($this->sources() as $name => [$actor, , $target]) {
            if (DB::getDriverName() === 'pgsql' && $name !== 'journal_entries') {
                DB::statement("ALTER TABLE $name DROP CONSTRAINT ace_".$name.'_actor');
            }
            Schema::table($name, function (Blueprint $table) use ($name, $actor, $target): void {
                $table->dropForeign('ace_'.$name.'_fk');
                $table->dropUnique('ace_'.$name.'_unique');
                $table->dropIndex('ace_'.$name.'_idx');
                $table->dropColumn('automatic_execution_id');
                if ($actor !== 'posted_by' || $target !== 'seller_id') {
                    $table->foreignId($actor)->nullable(false)->change();
                }
            });
        }
        Schema::dropIfExists('automatic_checkout_executions');
    }

    /** @return array<string,array{string,string,string}> */
    private function sources(): array
    {
        return [
            'draft_invoice_tax_applications' => ['applied_by', 'legal_entity_id', 'seller_id'],
            'order_invoice_bindings' => ['bound_by', 'order_id', 'order_id'],
            'order_receivable_postings' => ['posted_by', 'order_id', 'order_id'],
            'journal_entries' => ['posted_by', 'legal_entity_id', 'seller_id'],
            'hosted_checkout_reservations' => ['reserved_by', 'order_id', 'order_id'],
        ];
    }
};
