<?php

namespace Modules\Finance\Database\Seeders;

use App\Support\Seeding\DemoData;
use Illuminate\Database\Seeder;

class FinanceDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        DemoData::assertAllowed();

        $this->call(FinanceDemoSeeder::class);
    }
}
