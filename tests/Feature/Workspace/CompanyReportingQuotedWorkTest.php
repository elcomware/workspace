<?php

namespace Tests\Feature\Workspace;

use App\Contracts\Calendar\CompanyReportingYears;
use App\Contracts\Sales\QuotedWork;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Actions\CreateLegalEntity;
use Modules\Access\Actions\GrantRoleAssignment;
use Modules\Access\Actions\SetOrganizationReportingYear;
use Modules\Access\Models\Role;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
use Modules\Sales\Actions\CreateAccount;
use Modules\Strategy\Services\DirectionDashboardData;
use Tests\TestCase;

final class CompanyReportingQuotedWorkTest extends TestCase
{
    use RefreshDatabase;

    public function test_company_reporting_uses_explicit_boundaries_without_relabeling_legacy_years(): void
    {
        $this->seed(JurisdictionPackSeeder::class);
        $this->travelTo(Carbon::parse('2026-07-01 12:00'));
        [$org, $actor, $opportunity] = $this->fixture('company-window');
        [$other, , $foreignOpportunity] = $this->fixture('company-decoy');
        $entity = app(CreateLegalEntity::class)->handle($org, $actor, ['name' => 'October entity', 'legal_form' => 'SARL', 'country' => 'TG', 'fiscal_year_start_month' => 10]);
        $this->proposal($org, $opportunity, 'BEFORE', 'XOF', 'sent', '2026-06-30 23:59:59', 100);
        $this->proposal($org, $opportunity, 'OPEN', 'XOF', 'sent', '2026-07-01 00:00:00', 7, true);
        $this->proposal($org, $opportunity, 'CLOSE', 'USD', 'accepted', '2027-06-30 23:59:59', 3);
        $this->proposal($org, $opportunity, 'NEXT', 'XOF', 'sent', '2027-07-01 00:00:00', 11);
        $this->proposal($org, $opportunity, 'DRAFT', 'XOF', 'draft', '2026-07-02 00:00:00', 100);
        $this->proposal($other, $foreignOpportunity, 'DECOY', 'XOF', 'sent', '2026-07-02 00:00:00', 100);
        $this->proposal($org, $opportunity, 'STUB-END', 'XOF', 'sent', '2028-03-31 23:59:59', 13);
        $this->proposal($org, $opportunity, 'NEW-FULL', 'XOF', 'sent', '2028-04-01 00:00:00', 17);

        $calendar = app(CompanyReportingYears::class);
        $this->assertNull($calendar->resolve($org->id, '2026-07-01'));
        $direction = app(DirectionDashboardData::class);
        $before = $direction->forOrganization($org, $actor);
        $this->assertNull($before['direction']['companyQuotedWork']['period']);
        app(SetOrganizationReportingYear::class)->handle($org, $actor, 7, '2026-07-01');
        $after = $direction->forOrganization($org, $actor);
        $this->assertSame($before['lines'], $after['lines']);
        $this->assertSame($before['strategy'], $after['strategy']);
        $this->assertSame($before['direction']['activeYear'], $after['direction']['activeYear']);
        $this->assertSame($before['direction']['annualKpis'], $after['direction']['annualKpis']);
        $this->assertSame($before['direction']['stakeholderProfiles'], $after['direction']['stakeholderProfiles']);
        $this->assertSame('/work/'.$org->slug.'/access/calendars', $after['direction']['companyQuotedWork']['setupHref']);
        $this->assertSame(['start' => '2026-07-01', 'end' => '2027-06-30'], $after['direction']['companyQuotedWork']['period']);
        $totals = $after['direction']['companyQuotedWork']['totals'];
        $this->assertSame(['USD', 'XOF'], array_column($totals, 'currency'));
        $this->assertSame([1, 1], array_column($totals, 'proposals'));
        if (DB::connection()->getDriverName() === 'pgsql') {
            $this->assertSame(['3', '14'], array_column($totals, 'quotedValue'));
        } else {
            $this->assertSame([null, null], array_column($totals, 'quotedValue'));
        }
        app(SetOrganizationReportingYear::class)->handle($org, $actor, 4, '2027-07-01');
        $this->travelTo(Carbon::parse('2027-07-01 12:00'));
        $window = $calendar->resolve($org->id, '2027-07-01');
        $this->assertNotNull($window);
        $this->assertSame('2027-07-01', $window->start);
        $this->assertSame('2028-03-31', $window->end);
        $stub = app(QuotedWork::class)->summaryForPeriod($org->id, '2027-07-01', '2028-03-31');
        $this->assertSame([2], array_column($stub, 'proposals'));
        $this->travelTo(Carbon::parse('2028-04-01 12:00'));
        $this->assertSame('2029-03-31', $calendar->resolve($org->id, '2028-04-01')?->end);
        $this->assertSame(10, $entity->refresh()->fiscal_year_start_month);
        $user = User::factory()->create();
        $member = Membership::create(['organization_id' => $org->id, 'user_id' => $user->id, 'status' => 'active']);
        $this->assertNull($direction->forOrganization($org, $member)['direction']['companyQuotedWork']);
        $finance = Role::query()->where('organization_id', $org->id)->where('code', 'finance_officer')->firstOrFail();
        app(GrantRoleAssignment::class)->handle($org, $actor, ['member_id' => $member->id, 'role_id' => $finance->id]);
        $financeView = $direction->forOrganization($org, $member, section: 'annual')['direction']['companyQuotedWork'];
        $this->assertSame(['start' => '2028-04-01', 'end' => '2029-03-31'], $financeView['period']);
        $this->assertNull($financeView['setupHref']);
        $this->assertNull($calendar->resolve($other->id, '2028-04-01'));
    }

    /** @return array{Organization,Membership,int} */
    private function fixture(string $slug): array
    {
        $org = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Reporting QA', $slug, 'XOF');
        $actor = Membership::query()->where('organization_id', $org->id)->firstOrFail();
        $account = app(CreateAccount::class)->handle($org, $actor, ['name' => 'Synthetic reporting account', 'kind' => 'company', 'status' => 'active', 'website' => null, 'country' => 'TG', 'owner_id' => $actor->id]);
        $pipeline = DB::table('pipelines')->insertGetId(['organization_id' => $org->id, 'name' => 'Synthetic pipeline']);
        $stage = DB::table('pipeline_stages')->insertGetId(['organization_id' => $org->id, 'pipeline_id' => $pipeline, 'name' => 'Open', 'position' => 1, 'probability' => 0]);
        $opportunity = DB::table('opportunities')->insertGetId(['organization_id' => $org->id, 'account_id' => $account->id, 'stage_id' => $stage, 'owner_id' => $actor->id, 'title' => 'Synthetic opportunity', 'needs' => '', 'outputs' => '', 'forecast' => 0, 'currency' => 'XOF']);

        return [$org, $actor, (int) $opportunity];
    }

    private function proposal(Organization $org, int $opportunity, string $ref, string $currency, string $state, string $created, int $value, bool $twoLines = false): void
    {
        $id = DB::table('proposals')->insertGetId(['organization_id' => $org->id, 'opportunity_id' => $opportunity, 'reference' => $ref, 'revision' => 1, 'currency' => $currency, 'status' => $state, 'expires_on' => '2029-12-31', 'terms' => '', 'created_at' => $created]);
        foreach (range(1, $twoLines ? 2 : 1) as $position) {
            DB::table('proposal_lines')->insert(['organization_id' => $org->id, 'proposal_id' => $id, 'description' => 'Synthetic quotation', 'quantity' => '1', 'unit_price' => $value, 'tax_rate' => 0, 'position' => $position]);
        }
    }
}
