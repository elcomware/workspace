<?php

use App\Contracts\Access\LegalEntities;
use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Delivery\Actions\CreateProject;
use Modules\Finance\Actions\ApplyChartOfAccounts;
use Modules\Finance\Actions\IssueInvoices;
use Modules\Finance\Actions\RecordInvoicePayment;
use Modules\Finance\Actions\SaveInvoiceDraft;
use Modules\Finance\Models\LedgerAccount;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
use Modules\Reporting\Actions\RunReport;
use Modules\Reporting\Models\Report;
use Modules\Sales\Actions\CreateAccount;
use Modules\Sales\Actions\EnsureDefaultPipeline;
use Modules\Sales\Models\Opportunity;
use Modules\Sales\Models\PipelineStage;
use Tests\TestCase;

final class FinanceReadPrivacyTest extends TestCase
{
    use RefreshDatabase;

    public function test_finance_html_json_and_csv_requires_organization_wide_authority(): void
    {
        $this->seed(JurisdictionPackSeeder::class);
        $dir = app(OrganizationProvisioning::class);
        $owner = User::factory()->create();
        $org = $dir->bootstrap($owner, 'Finance boundary', 'finance-read-boundary');
        $actor = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->sole();
        $member = User::factory()->create();
        $finance = User::factory()->create();
        $operations = User::factory()->create();
        $dir->addMember($org, $member, $member->name, 'member', $actor);
        $dir->addMember($org, $finance, $finance->name, 'finance_officer', $actor);
        $dir->addMember($org, $operations, $operations->name, 'operations_officer', $actor);
        $entity = app(LegalEntities::class)->primary($org->id);
        $this->assertNotNull($entity);
        app(ApplyChartOfAccounts::class)->handle($org, $entity->id);
        $account = LedgerAccount::query()->ofEntity($org->id, $entity->id)->where('code', '521')->sole();
        $day = now()->toDateString();
        $base = "/work/{$org->slug}/finance";
        $urls = [
            "?entity={$entity->id}&section=invoices", '?section=banking', '?section=journals', '?section=ledger', '?section=trial-balance', '?section=reports&view=health',
            "/export/ledger?account={$account->id}&from={$day}&to={$day}", "/export/trial-balance?from={$day}&as_at={$day}",
        ];
        foreach (['balance-sheet', 'profit-and-loss', 'cash-movements'] as $report) {
            $filter = $report === 'balance-sheet' ? "as_at={$day}" : "from={$day}&to={$day}";
            $urls[] = "/reports/{$report}?{$filter}";
            $urls[] = "/export/{$report}?{$filter}";
        }
        foreach ([$member, $operations] as $user) {
            foreach ($urls as $url) {
                $this->actingAs($user)->get($base.$url)->assertForbidden();
            }
        }
        foreach ([$finance, $owner] as $user) {
            foreach ($urls as $url) {
                $this->actingAs($user)->get($base.$url)->assertOk();
            }
        }
        $this->actingAs(User::factory()->create())->get($base)->assertNotFound();
    }

    public function test_reporting_and_ecosystem_preserve_nonfinance_data_without_billing(): void
    {
        $this->seed(JurisdictionPackSeeder::class);
        $dir = app(OrganizationProvisioning::class);
        $owner = User::factory()->create();
        $org = $dir->bootstrap($owner, 'Proof office', 'sensitive-billing');
        $actor = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->sole();
        $ops = User::factory()->create();
        $dir->addMember($org, $ops, $ops->name, 'operations_officer', $actor);
        $entity = app(LegalEntities::class)->primary($org->id);
        $this->assertNotNull($entity);
        $account = app(CreateAccount::class)->handle($org, $actor, [
            'name' => 'Scope Client', 'kind' => 'client', 'status' => 'active', 'website' => null, 'country' => 'TG', 'owner_id' => $actor->id,
        ]);
        app(EnsureDefaultPipeline::class)->handle($org);
        Opportunity::create([
            'organization_id' => $org->id, 'account_id' => $account->id, 'stage_id' => PipelineStage::query()->where('organization_id', $org->id)->firstOrFail()->id,
            'owner_id' => $actor->id, 'title' => 'Sales opportunity', 'needs' => '', 'outputs' => '', 'forecast' => 400, 'currency' => 'XOF',
        ]);
        $project = app(CreateProject::class)->handle($org, $actor, [
            'account_id' => $account->id, 'contract_id' => null, 'manager_id' => $actor->id, 'status' => 'active',
            'code' => 'PR1', 'name' => 'Scoped project', 'starts' => now()->subWeek()->toDateString(), 'ends' => null, 'currency' => 'XOF',
        ]);
        $invoice = app(SaveInvoiceDraft::class)->handle($org, $actor, [
            'project_id' => $project->id, 'title' => 'Private amount', 'amount' => 710002.12, 'due' => now()->addWeek()->toDateString(),
        ], null, $entity->id);
        app(IssueInvoices::class)->handle($org, $actor, [$invoice->id]);
        app(RecordInvoicePayment::class)->handle($org, $actor, $invoice->refresh(), ['amount' => 18007.25, 'date' => now()->toDateString(), 'reference' => 'Private receipt']);
        $protected = Report::create(['organization_id' => $org->id, 'owner_id' => $actor->id, 'name' => 'Private finance report', 'source' => 'finance_ledger', 'chart_type' => 'bar', 'scope' => 'organization', 'filters' => []]);
        app(RunReport::class)->handle($org, $actor, $protected);
        $reporting = "/work/{$org->slug}/reporting";
        $integrations = "/work/{$org->slug}/integrations";

        $this->actingAs($ops)->get($reporting)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('links.finance', false)->missing('sources')->missing('previews')
            ->missing('reports')->missing('runs')->where('overview.received', null)->where('overview.movements', [])
            ->where('overview.projects.0.paid', null)->where('overview.projects.0.name', 'Scoped project'));
        $this->actingAs($ops)->get($integrations)->assertOk()->assertInertia(fn (Assert $page) => $page->missing('ecosystem'));
        $this->actingAs($ops)->get($integrations.'?view=ecosystem')->assertOk()->assertInertia(fn (Assert $page) => $page->missing('ecosystem.journeys'));
        $this->actingAs($ops)->get($integrations.'?view=ecosystem&tab=journey')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('ecosystem.journeys.0.project.invoiced', null)->where('ecosystem.journeys.0.project.received', null)
            ->where('ecosystem.journeys.0.title', 'Sales opportunity'));
        $this->actingAs($ops)->post($reporting, ['name' => 'Denied', 'source' => 'finance_ledger', 'chart_type' => 'bar', 'scope' => 'organization'])->assertForbidden();
        $this->actingAs($ops)->post($reporting.'/'.$protected->id.'/run')->assertNotFound();
        $this->assertDatabaseCount('report_runs', 1);
        $this->actingAs($ops)->post($reporting, ['name' => 'Allowed', 'source' => 'sales_pipeline', 'chart_type' => 'bar', 'scope' => 'organization'])->assertRedirect();
        $ordinary = Report::query()->where('name', 'Allowed')->sole();
        $this->actingAs($ops)->post($reporting.'/'.$ordinary->id.'/run')->assertRedirect();
        $this->assertDatabaseCount('report_runs', 2);
        $this->actingAs($owner)->get($reporting)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('links.finance', true)->missing('sources')->missing('previews')
            ->missing('reports')->missing('runs')->where('overview.received', 18007.25)->has('overview.movements', 2)
            ->where('overview.projects.0.paid', 18007.25));
        $this->actingAs($owner)->get($integrations)->assertOk()->assertInertia(fn (Assert $page) => $page->missing('ecosystem'));
        $this->actingAs($owner)->get($integrations.'?view=ecosystem')->assertOk()->assertInertia(fn (Assert $page) => $page->missing('ecosystem.journeys'));
        $this->actingAs($owner)->get($integrations.'?view=ecosystem&tab=journey')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('ecosystem.journeys.0.project.invoiced', 710002.12)->where('ecosystem.journeys.0.project.received', 18007.25));
    }
}
