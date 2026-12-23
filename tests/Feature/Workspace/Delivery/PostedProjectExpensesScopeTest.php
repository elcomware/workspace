<?php

use App\Contracts\Finance\ProjectExpenses;
use App\Models\Organization;
use Database\Seeders\WorkspaceDemoSeeder;
use Illuminate\Support\Facades\DB;
use Tests\Support\PostedProjectExpenseFixture;

it('reads only admitted posted expenses and preserves same-day and optional title grouping', function (): void {
    $this->travelTo(now()->setDate(2026, 6, 10));
    app(WorkspaceDemoSeeder::class)->run();
    $org = Organization::query()->where('slug', 'elcomware-studio')->firstOrFail();
    [$visible, $other] = DB::table('projects')->where('organization_id', $org->id)->orderBy('id')->pluck('id')->map(fn ($id): int => (int) $id)->all();
    $journal = PostedProjectExpenseFixture::forSeededOrganization($org);
    $journal->add($visible, 'SYN-COST-1', '25.5000');
    $journal->add($visible, 'SYN-COST-2', '4.0000', creditExpense: true);
    $journal->add($visible, 'SYN-COST-DRAFT', '9999.0000', status: 'draft');
    $journal->add($other, 'SYN-COST-OUTSIDE', '103.1250');
    $expenses = app(ProjectExpenses::class);
    DB::flushQueryLog();
    DB::enableQueryLog();
    try {
        $rows = collect($expenses->dailyForProjects($org->id, [$visible], $other))->all();
        $queries = DB::getQueryLog();
        DB::flushQueryLog();
        $empty = collect($expenses->dailyForProjects($org->id, []))->all();
        $emptyQueries = DB::getQueryLog();
    } finally {
        DB::disableQueryLog();
        DB::flushQueryLog();
    }
    expect($rows)->toHaveCount(1)->and($rows[0]->project_id)->toBe($visible)
        ->and($rows[0]->amount)->toBe(21.5)->and($rows[0]->day)->toBe('2026-06-10')->and($rows[0]->title)->toBeNull()
        ->and($queries)->toHaveCount(1)->and($queries[0]['query'])->toContain('"l"."project_id" in')
        ->and($empty)->toBe([])->and($emptyQueries)->toBe([]);
    $detailed = collect($expenses->dailyForProjects($org->id, [$visible], $visible))->keyBy('title');
    expect($detailed->keys()->sort()->values()->all())->toBe(['SYN-COST-1 · Synthetic expense detail', 'SYN-COST-2 · Synthetic expense detail'])
        ->and($detailed->sum('amount'))->toBe(21.5);
    $legacy = collect($expenses->daily($org->id, $visible));
    expect($legacy->where('project_id', $other)->sole()->title)->toBeNull()
        ->and($legacy->where('project_id', $other)->sole()->amount)->toBe(103.125);
});
