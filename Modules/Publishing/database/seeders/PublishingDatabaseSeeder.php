<?php

namespace Modules\Publishing\Database\Seeders;

use Illuminate\Database\Seeder;

class PublishingDatabaseSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $this->call([
            LocalesDemoSeeder::class,
            CmsDemoSeeder::class,
            PagesDemoSeeder::class,
            MenusDemoSeeder::class,
        ]);
    }
}
