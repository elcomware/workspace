<?php

namespace Modules\Publishing\Database\Seeders;

use App\Support\Seeding\DemoData;
use Illuminate\Database\Seeder;

class PublishingDatabaseSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DemoData::assertAllowed();

        $this->call([
            LocalesDemoSeeder::class,
            CmsDemoSeeder::class,
            PagesDemoSeeder::class,
            MenusDemoSeeder::class,
        ]);
    }
}
