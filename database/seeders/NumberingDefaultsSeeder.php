<?php

namespace Database\Seeders;

use App\Support\Numbering\NumberingSchemes;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** Gives every organisation the ready-made reference patterns it does not have yet. Safe to run twice. */
class NumberingDefaultsSeeder extends Seeder
{
    public function run(NumberingSchemes $schemes): void
    {
        foreach (DB::table('organizations')->pluck('id') as $organizationId) {
            $schemes->ensureDefaults((int) $organizationId);
        }
    }
}
