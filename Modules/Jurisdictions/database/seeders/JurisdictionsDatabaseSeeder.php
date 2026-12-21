<?php

namespace Modules\Jurisdictions\Database\Seeders;

use Illuminate\Database\Seeder;

class JurisdictionsDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(JurisdictionPackSeeder::class);
    }
}
