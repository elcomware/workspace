<?php

namespace Modules\Finance\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Models\LegalEntity;
use Modules\Finance\Services\FiscalCalendar;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
use Tests\TestCase;

final class AuthoritativeAccountingYearsTest extends TestCase
{
    use RefreshDatabase;

    public function test_date_effective_finance_reports_require_explicit_ranges_when_earlier_history_is_unknown(): void
    {
        $this->seed(JurisdictionPackSeeder::class);
        $this->travelTo(Carbon::parse('2027-08-12 12:00'));
        $owner = User::factory()->create();
        $org = app(BootstrapOrganization::class)->handle($owner, 'Calendar office', 'calendar-office', 'XOF');
        $actor = $org->memberships()->firstOrFail();
        $entity = LegalEntity::query()->where('organization_id', $org->id)->firstOrFail();
        $url = "/work/{$org->slug}/finance";
        $this->actingAs($owner)->get($url.'?section=trial-balance&as_at=2026-06-01')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('data.yearStart', '2026-01-01'));
        foreach ([['2026-01-01', '2026-12-31', 1], ['2027-01-01', '2027-06-30', 7], ['2027-07-01', '2028-06-30', 7]] as [$start, $end, $month]) {
            DB::table('entity_accounting_year_windows')->insert([
                'organization_id' => $org->id, 'legal_entity_id' => $entity->id, 'starts_on' => $start, 'ends_on' => $end,
                'start_month' => $month, 'confirmed_by' => $actor->id, 'confirmed_at' => now(),
            ]);
        }
        $this->get($url.'?section=trial-balance&as_at=2027-05-31')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('data.yearStart', '2027-01-01')->where('reportIssue', null));
        $this->get($url.'?section=overview')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('data.yearStart', '2027-07-01'));
        $this->get($url.'?section=trial-balance&as_at=2025-12-31')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('reportIssue.code', 'accounting_year_not_recorded')->missing('data.trial'));
        $this->get($url.'?section=trial-balance&as_at=2025-12-31&from=2025-03-01')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('data.yearStart', '2025-03-01')->where('reportIssue', null));
        $this->getJson($url.'/reports/profit-and-loss?to=2027-08-01')->assertOk()->assertJsonPath('period.from', '2027-07-01');
        $this->getJson($url.'/reports/cash-movements?to=2027-08-01')->assertOk()->assertJsonPath('from', '2027-07-01');
        $this->getJson($url.'/reports/profit-and-loss?to=2025-12-31')->assertUnprocessable()
            ->assertJsonPath('reportIssue.code', 'accounting_year_not_recorded');
        $this->getJson($url.'/reports/cash-movements?from=2025-03-01&to=2025-12-31')->assertOk()->assertJsonPath('from', '2025-03-01');
        $this->get($url.'?section=ledger&to=2025-12-31')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('reportIssue.code', 'accounting_year_not_recorded')->where('data.from', ''));
        $this->get($url.'?section=ledger&to=2025-12-31&from=2025-03-01')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('data.from', '2025-03-01')->where('reportIssue', null));
    }

    public function test_trial_balance_rejects_a_malformed_explicit_date_without_a_report_or_csv(): void
    {
        $this->seed(JurisdictionPackSeeder::class);
        $this->travelTo(Carbon::parse('2027-08-12 12:00'));
        $owner = User::factory()->create();
        $org = app(BootstrapOrganization::class)->handle($owner, 'Calendar office', 'calendar-office', 'XOF');
        $url = "/work/{$org->slug}/finance";
        $this->actingAs($owner)->get($url.'?section=trial-balance')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('data.asAt', '2027-08-12')->where('reportIssue', null)->has('data.trial'));

        foreach (['2026-02-30', '', 'invalid', ['2026-02-01']] as $invalid) {
            $urlQuery = http_build_query(['as_at' => $invalid, 'from' => '2026-01-01']);
            $this->get($url.'?section=trial-balance&'.$urlQuery)->assertOk()
                ->assertInertia(fn (Assert $page) => $page->where('reportIssue.code', 'invalid_ledger_range')
                    ->where('data.asAt', '')->where('data.explicitFrom', '2026-01-01')->missing('data.trial'));
            $this->getJson($url.'/export/trial-balance?'.$urlQuery)
                ->assertUnprocessable()->assertJsonValidationErrors('as_at')->assertHeaderMissing('Content-Disposition');
        }

        $this->get($url.'?section=trial-balance&as_at=2024-02-29')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('data.asAt', '2024-02-29')->where('reportIssue', null)->has('data.trial'));
    }

    public function test_stub_period_generation_respects_its_real_end_and_keeps_retained_closed_history(): void
    {
        $this->seed(JurisdictionPackSeeder::class);
        $this->travelTo(Carbon::parse('2027-02-12 12:00'));
        $owner = User::factory()->create();
        $org = app(BootstrapOrganization::class)->handle($owner, 'Calendar office', 'calendar-office', 'XOF');
        $actor = $org->memberships()->firstOrFail();
        $entity = LegalEntity::query()->where('organization_id', $org->id)->firstOrFail();
        DB::table('entity_accounting_year_windows')->insert([
            'organization_id' => $org->id, 'legal_entity_id' => $entity->id, 'starts_on' => '2027-01-01', 'ends_on' => '2027-06-30',
            'start_month' => 7, 'confirmed_by' => $actor->id, 'confirmed_at' => now(),
        ]);
        $closed = DB::table('fiscal_periods')->insertGetId([
            'organization_id' => $org->id, 'legal_entity_id' => $entity->id, 'starts' => '2026-03-01', 'ends' => '2026-03-31',
            'status' => 'closed', 'closed_at' => now(),
        ]);
        $calendar = app(FiscalCalendar::class);
        $calendar->ensureYear($org->id, $entity->id, '2027-02-01', 1);
        $periods = DB::table('fiscal_periods')->where('organization_id', $org->id)->where('starts', '>=', '2027-01-01');
        self::assertSame(6, $periods->count());
        self::assertSame('2027-06-30', substr((string) $periods->max('ends'), 0, 10));
        $this->actingAs($owner)->get("/work/{$org->slug}/finance?section=periods")->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('data.periods.0.accountingYear.end', '2027-06-30')
                ->where('data.periods.6.accountingYear', null));
        $this->post("/work/{$org->slug}/finance/periods/next-year", ['entity' => $entity->id])->assertRedirect();
        self::assertSame(12, DB::table('fiscal_periods')->where('organization_id', $org->id)
            ->whereDate('starts', '>=', '2027-07-01')->whereDate('ends', '<=', '2028-06-30')->count());
        self::assertSame($closed, $calendar->periodFor($org->id, $entity->id, '2026-03-01', 1)->id);
        $this->assertDatabaseHas('fiscal_periods', ['id' => $closed, 'status' => 'closed']);
        $this->expectException(ValidationException::class);
        $calendar->periodFor($org->id, $entity->id, '2026-04-01', 1);
    }
}
