<?php

use Database\Seeders\WorkspaceDemoSeeder;
use Illuminate\Support\Facades\DB;
use Modules\Access\Database\Seeders\AccessDatabaseSeeder;

it('seeds the named prototype desks as peers and retains custom nesting', function (): void {
    app(WorkspaceDemoSeeder::class)->run();
    app(AccessDatabaseSeeder::class)->run();

    $org = DB::table('organizations')->where('slug', 'elcomware-studio')->value('id');
    $desks = DB::table('units')->where('organization_id', $org)->whereIn('code', ['DIR', 'DEL', 'PPL', 'FIN', 'REV', 'SAL', 'OPS', 'COM', 'MKT'])->get()->keyBy('code');
    expect($desks)->toHaveCount(9)
        ->and($desks->pluck('parent_id')->filter())->toBeEmpty();

    // Re-running the demo seeder corrects the obsolete seeded Direction parent
    // but preserves a distinct, deliberately configured reporting line.
    DB::table('units')->where('id', $desks['DEL']->id)->update(['parent_id' => $desks['DIR']->id]);
    DB::table('units')->where('id', $desks['PPL']->id)->update(['parent_id' => $desks['OPS']->id]);
    app(AccessDatabaseSeeder::class)->run();

    expect(DB::table('units')->where('id', $desks['DEL']->id)->value('parent_id'))->toBeNull()
        ->and(DB::table('units')->where('id', $desks['PPL']->id)->value('parent_id'))->toBe($desks['OPS']->id)
        ->and(DB::table('units')->where('organization_id', $org)->count())->toBe(9);
});
