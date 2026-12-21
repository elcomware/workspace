<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Periods are months. This adds the history of closing and reopening a period, and turns any
 * open period that spans more than one month (the old yearly period) into monthly periods,
 * moving its entries to the month they belong to.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fiscal_periods', function (Blueprint $table): void {
            $table->timestampTz('closed_at')->nullable();
        });

        Schema::create('fiscal_period_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('legal_entity_id');
            $table->foreignId('period_id');
            $table->string('action', 16);
            $table->foreignId('actor_id')->nullable();
            $table->string('reason', 500)->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'period_id', 'created_at']);
            $table->index(['organization_id', 'legal_entity_id']);
            $table->index(['organization_id', 'actor_id']);
            $table->foreign(['organization_id', 'legal_entity_id'])->references(['organization_id', 'id'])->on('legal_entities')->restrictOnDelete();
            $table->foreign(['organization_id', 'period_id'])->references(['organization_id', 'id'])->on('fiscal_periods')->restrictOnDelete();
            $table->foreign(['organization_id', 'actor_id'])->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE fiscal_period_events ADD CONSTRAINT fiscal_period_events_action_check CHECK (action IN ('closed', 'reopened'))");
        }

        DB::statement('UPDATE fiscal_periods SET closed_at = updated_at WHERE status = \'closed\' AND closed_at IS NULL');

        $years = DB::table('fiscal_periods')->where('status', 'open')->orderBy('id')->get()
            ->filter(fn (object $p): bool => Carbon::parse($p->starts)->diffInDays(Carbon::parse($p->ends)) > 31);
        foreach ($years as $year) {
            DB::transaction(function () use ($year): void {
                $cursor = Carbon::parse($year->starts)->startOfDay();
                $last = Carbon::parse($year->ends)->startOfDay();
                while ($cursor->lessThanOrEqualTo($last)) {
                    $end = $cursor->copy()->endOfMonth()->startOfDay();
                    if ($end->greaterThan($last)) {
                        $end = $last->copy();
                    }
                    $id = DB::table('fiscal_periods')->insertGetId([
                        'organization_id' => $year->organization_id,
                        'legal_entity_id' => $year->legal_entity_id,
                        'starts' => $cursor->toDateString(),
                        'ends' => $end->toDateString(),
                        'status' => 'open',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    DB::table('journal_entries')
                        ->where('organization_id', $year->organization_id)->where('period_id', $year->id)
                        ->whereBetween('transaction_date', [$cursor->toDateString(), $end->toDateString()])
                        ->update(['period_id' => $id]);
                    DB::statement('UPDATE depreciation_entries SET period_id = ? WHERE organization_id = ? AND period_id = ? AND entry_id IN (SELECT id FROM journal_entries WHERE organization_id = ? AND period_id = ?)', [$id, $year->organization_id, $year->id, $year->organization_id, $id]);
                    $cursor = $end->copy()->addDay();
                }
                $left = DB::table('journal_entries')->where('organization_id', $year->organization_id)->where('period_id', $year->id)->exists()
                    || DB::table('depreciation_entries')->where('organization_id', $year->organization_id)->where('period_id', $year->id)->exists();
                if (! $left) {
                    DB::table('fiscal_periods')->where('id', $year->id)->delete();
                }
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('fiscal_period_events');
        Schema::table('fiscal_periods', fn (Blueprint $table) => $table->dropColumn('closed_at'));
    }
};
