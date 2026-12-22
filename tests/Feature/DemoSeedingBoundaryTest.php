<?php

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\WorkspaceDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Database\Seeders\AccessDatabaseSeeder;
use Modules\Catalogue\Database\Seeders\CatalogueDatabaseSeeder;
use Modules\Communications\Database\Seeders\CommunicationsDatabaseSeeder;
use Modules\Delivery\Database\Seeders\DeliveryDatabaseSeeder;
use Modules\Delivery\Database\Seeders\DependencySeeder;
use Modules\Delivery\Database\Seeders\DiscoveryActualsSeeder;
use Modules\Delivery\Database\Seeders\GateSeeder;
use Modules\Delivery\Database\Seeders\PlanSeeder;
use Modules\Delivery\Database\Seeders\RegisterSeeder;
use Modules\Finance\Database\Seeders\FinanceDatabaseSeeder;
use Modules\Finance\Database\Seeders\FinanceDemoSeeder;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
use Modules\Marketing\Database\Seeders\MarketingDatabaseSeeder;
use Modules\Media\Database\Seeders\MediaDatabaseSeeder;
use Modules\Performance\Database\Seeders\PerformanceDatabaseSeeder;
use Modules\Publishing\Database\Seeders\CmsDemoSeeder;
use Modules\Publishing\Database\Seeders\LocalesDemoSeeder;
use Modules\Publishing\Database\Seeders\MenusDemoSeeder;
use Modules\Publishing\Database\Seeders\PagesDemoSeeder;
use Modules\Publishing\Database\Seeders\PublishingDatabaseSeeder;
use Modules\Sales\Database\Seeders\SalesDatabaseSeeder;
use Modules\Strategy\Database\Seeders\StrategyDatabaseSeeder;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('blocks every forced demo seed before database access even when a matching organisation exists', function (): void {
    $owner = User::factory()->create();
    app(BootstrapOrganization::class)->handle($owner, 'QA production boundary', 'elcomware-studio', 'XOF');
    // Both a runtime CLI override and a mismatched config must fail closed.
    config(['app.env' => 'production']);
    $classes = [
        DatabaseSeeder::class, WorkspaceDemoSeeder::class,
        AccessDatabaseSeeder::class, CatalogueDatabaseSeeder::class, CommunicationsDatabaseSeeder::class,
        DeliveryDatabaseSeeder::class, DependencySeeder::class, DiscoveryActualsSeeder::class, GateSeeder::class, PlanSeeder::class, RegisterSeeder::class,
        FinanceDatabaseSeeder::class, FinanceDemoSeeder::class, MarketingDatabaseSeeder::class, MediaDatabaseSeeder::class,
        PerformanceDatabaseSeeder::class, PublishingDatabaseSeeder::class, CmsDemoSeeder::class, LocalesDemoSeeder::class, MenusDemoSeeder::class, PagesDemoSeeder::class,
        SalesDatabaseSeeder::class, StrategyDatabaseSeeder::class,
    ];

    foreach ($classes as $class) {
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            expect(fn () => Artisan::call('db:seed', ['--class' => $class, '--force' => true]))
                ->toThrow(RuntimeException::class, 'Demo data may only be seeded in local or testing environments.');
            expect(DB::getQueryLog())->toBe([]);
        } finally {
            DB::disableQueryLog();
        }
    }
    expect(User::query()->count())->toBe(1)
        ->and(DB::table('organizations')->count())->toBe(1)
        ->and(DB::table('projects')->count())->toBe(0)
        ->and(DB::table('invoices')->count())->toBe(0);
});

it('does not allow a testing config to override the production runtime', function (): void {
    $this->app['env'] = 'production';
    config(['app.env' => 'testing']);

    expect(fn () => (new WorkspaceDemoSeeder)->run())
        ->toThrow(RuntimeException::class, 'Demo data may only be seeded in local or testing environments.');
    expect(User::query()->count())->toBe(0);
});

it('initialises only missing jurisdiction reference rows outside local and testing and preserves existing reference metadata', function (): void {
    $this->app['env'] = 'production';
    config(['app.env' => 'production']);
    expect(Artisan::call('db:seed', ['--class' => JurisdictionPackSeeder::class, '--force' => true]))->toBe(0);
    expect(DB::table('jurisdiction_packs')->count())->toBe(19)
        ->and(DB::table('jurisdiction_pack_accounts')->count())->toBe(121)
        ->and(DB::table('jurisdiction_tax_rates')->count())->toBe(0)
        ->and(DB::table('jurisdiction_filing_obligations')->count())->toBe(0);
    DB::table('jurisdiction_packs')->where('code', 'TG')->update(['source' => 'QA retained reference source', 'status' => 'verified']);
    DB::table('jurisdiction_pack_accounts')->where('pack_code', 'SYSCOHADA-2017')->where('code', '101')->update(['name_en' => 'QA retained account name']);
    expect(Artisan::call('db:seed', ['--class' => JurisdictionPackSeeder::class, '--force' => true]))->toBe(0);
    expect(DB::table('jurisdiction_packs')->where('code', 'TG')->value('source'))->toBe('QA retained reference source')
        ->and(DB::table('jurisdiction_packs')->where('code', 'TG')->value('status'))->toBe('verified')
        ->and(DB::table('jurisdiction_pack_accounts')->where('pack_code', 'SYSCOHADA-2017')->where('code', '101')->value('name_en'))->toBe('QA retained account name')
        ->and(DB::table('jurisdiction_tax_rates')->count())->toBe(0)
        ->and(DB::table('jurisdiction_filing_obligations')->count())->toBe(0);
});
