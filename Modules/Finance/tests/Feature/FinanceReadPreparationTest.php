<?php

namespace Modules\Finance\Tests\Feature;

use App\Contracts\Access\LegalEntities;
use App\Contracts\Access\LegalEntitySummary;
use App\Contracts\Calendar\AccountingYearWindow;
use App\Contracts\Jurisdictions\JurisdictionPacks;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Finance\Actions\ApplyChartOfAccounts;
use Modules\Finance\Services\FinanceEntities;
use Modules\Finance\Services\FiscalCalendar;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
use Tests\TestCase;

final class FinanceReadPreparationTest extends TestCase
{
    use RefreshDatabase;

    public function test_complete_fiscal_window_is_not_locked_or_written_on_an_ordinary_read(): void
    {
        $this->seed(JurisdictionPackSeeder::class);
        $this->travelTo(now()->setDate(2027, 2, 12));
        $owner = User::factory()->create();
        $org = app(BootstrapOrganization::class)->handle($owner, 'Synthetic calendar', 'read-calendar', 'XOF');
        $actor = $org->memberships()->firstOrFail();
        $entity = app(LegalEntities::class)->primary($org->id);
        self::assertNotNull($entity);
        DB::table('entity_accounting_year_windows')->insert(['organization_id' => $org->id, 'legal_entity_id' => $entity->id, 'starts_on' => '2027-01-01', 'ends_on' => '2027-06-30', 'start_month' => 7, 'confirmed_by' => $actor->id, 'confirmed_at' => now()]);
        // First opening still provisions the chart and exactly the short window.
        app(FinanceEntities::class)->prepare($org, $entity);
        $periods = DB::table('fiscal_periods')->where('organization_id', $org->id)->where('legal_entity_id', $entity->id);
        self::assertSame(6, $periods->count());
        $closed = $periods->whereDate('starts', '2027-01-01')->value('id');
        self::assertNotNull($closed);
        DB::table('fiscal_periods')->where('id', $closed)->update(['status' => 'closed', 'closed_at' => now()]);
        // A complete window must not ask the write-lock contract at all, even on SQLite.
        $directory = new class implements LegalEntities
        {
            public function forOrganization(int $organizationId): array
            {
                return [];
            }

            public function primary(int $organizationId): ?LegalEntitySummary
            {
                return null;
            }

            public function find(int $organizationId, int $id): ?LegalEntitySummary
            {
                return null;
            }

            public function lock(int $organizationId, ?int $id): ?LegalEntitySummary
            {
                throw new \LogicException('Established reads must not acquire a legal-entity lock.');
            }
        };
        $prepare = new FinanceEntities($directory, app(JurisdictionPacks::class), app(ApplyChartOfAccounts::class), app(FiscalCalendar::class));
        DB::enableQueryLog();
        DB::flushQueryLog();
        $prepare->prepare($org, $entity);
        $reads = DB::getQueryLog();
        DB::disableQueryLog();
        foreach ($reads as $read) {
            self::assertMatchesRegularExpression('/^select\b/i', $read['query']);
            self::assertStringNotContainsString('for update', strtolower($read['query']));
        }
        $this->assertDatabaseHas('fiscal_periods', ['id' => $closed, 'status' => 'closed']);
        // An objectively missing month must still be provisioned via the original lock path.
        DB::table('fiscal_periods')->where('organization_id', $org->id)->where('legal_entity_id', $entity->id)->whereDate('starts', '2027-03-01')->delete();
        app(FinanceEntities::class)->prepare($org, $entity);
        self::assertSame(6, DB::table('fiscal_periods')->where('organization_id', $org->id)->where('legal_entity_id', $entity->id)->count());
        self::assertTrue(DB::table('fiscal_periods')->where('organization_id', $org->id)->where('legal_entity_id', $entity->id)->whereDate('starts', '2027-03-01')->where('status', 'open')->exists());
        $this->assertDatabaseHas('fiscal_periods', ['id' => $closed, 'status' => 'closed']);
    }

    public function test_preflight_uses_the_same_overlap_and_partial_window_rules_as_provisioning(): void
    {
        $this->seed(JurisdictionPackSeeder::class);
        $a = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Synthetic A', 'read-calendar-a', 'XOF');
        $b = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Synthetic B', 'read-calendar-b', 'XOF');
        $first = app(LegalEntities::class)->primary($a->id);
        $other = app(LegalEntities::class)->primary($b->id);
        self::assertNotNull($first);
        self::assertNotNull($other);
        $partial = new AccountingYearWindow('2027-02-10', '2027-04-15', 2, true);
        $closed = DB::table('fiscal_periods')->insertGetId(['organization_id' => $a->id, 'legal_entity_id' => $first->id, 'starts' => '2027-02-14', 'ends' => '2027-02-28', 'status' => 'closed', 'closed_at' => now()]);
        $calendar = app(FiscalCalendar::class);
        self::assertTrue($calendar->hasMissingPeriods($a->id, $first->id, $partial));
        $calendar->ensureWindow($a->id, $first->id, $partial);
        self::assertFalse($calendar->hasMissingPeriods($a->id, $first->id, $partial));
        self::assertTrue($calendar->hasMissingPeriods($b->id, $other->id, $partial));
        self::assertSame(3, DB::table('fiscal_periods')->where('organization_id', $a->id)->where('legal_entity_id', $first->id)->count());
        self::assertTrue(DB::table('fiscal_periods')->where('organization_id', $a->id)->where('legal_entity_id', $first->id)->whereDate('starts', '2027-04-01')->whereDate('ends', '2027-04-15')->exists());
        $this->assertDatabaseHas('fiscal_periods', ['id' => $closed, 'status' => 'closed']);
        self::assertSame(0, DB::table('fiscal_periods')->where('organization_id', $b->id)->where('legal_entity_id', $other->id)->count());
    }
}
