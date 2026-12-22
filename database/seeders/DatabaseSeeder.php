<?php

namespace Database\Seeders;

use App\Support\Seeding\DemoData;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use Nwidart\Modules\Facades\Module;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Modules whose rows other modules build on come first: Access owns the
     * organisation structure, Media and Publishing own the content that
     * Catalogue and Marketing point at, Sales feeds Delivery's projects.
     * Any module not listed here is seeded afterwards in alphabetical order.
     *
     * @var list<string>
     */
    private const MODULE_ORDER = [
        'Jurisdictions',
        'Access',
        'Media',
        'Publishing',
        'Catalogue',
        'Sales',
        'Delivery',
        'Marketing',
        'Documents',
        'Communications',
        'Support',
        'Portal',
        'Finance',
        'Operations',
        'People',
        'Payroll',
        'Performance',
        'Strategy',
    ];

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        DemoData::assertAllowed();

        $this->call(WorkspaceDemoSeeder::class);
        $this->call(NumberingDefaultsSeeder::class);

        // Each module seeds its own demo data on top of the core organisation and people.
        $installed = collect(Module::allEnabled())->map(fn ($module): string => $module->getName())->values();
        $ordered = collect(self::MODULE_ORDER)->filter(fn (string $name): bool => $installed->contains($name))
            ->merge($installed->diff(self::MODULE_ORDER)->sort());

        foreach ($ordered as $name) {
            Artisan::call('module:seed', ['module' => $name, '--force' => true], $this->command?->getOutput());
        }

        // Demo rows are written straight into the tables, so number them and let every counter continue after them.
        Artisan::call('numbering:sync-counters');
    }
}
