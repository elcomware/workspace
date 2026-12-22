<?php

namespace Modules\Finance\Tests\Feature;

use App\Contracts\Access\LegalEntities;
use App\Contracts\Access\OrganizationProvisioning;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
use Tests\TestCase;

final class ReportingRateRegisterTest extends TestCase
{
    use RefreshDatabase;

    public function test_records_and_corrects_explicit_entity_reporting_rates_without_inference_or_rewriting_history(): void
    {
        $this->seed(JurisdictionPackSeeder::class);
        $this->travelTo(now()->setDate(2027, 7, 14));
        $owner = User::factory()->create();
        $provision = app(OrganizationProvisioning::class);
        $org = $provision->bootstrap($owner, 'Synthetic reporting office', 'rate-register');
        $actor = $org->memberships()->firstOrFail();
        $entity = app(LegalEntities::class)->primary($org->id);
        self::assertNotNull($entity);
        $foreigner = User::factory()->create();
        $foreignOrg = $provision->bootstrap($foreigner, 'Other synthetic reporting office', 'other-rate-register');
        $foreign = app(LegalEntities::class)->primary($foreignOrg->id);
        self::assertNotNull($foreign);
        $finance = User::factory()->create();
        $ordinary = User::factory()->create();
        $provision->addMember($org, $finance, $finance->name, 'finance_officer', $actor);
        $provision->addMember($org, $ordinary, $ordinary->name, 'member', $actor);
        DB::table('entity_accounting_year_windows')->insert([
            'organization_id' => $org->id, 'legal_entity_id' => $entity->id, 'starts_on' => '2027-07-01',
            'ends_on' => '2028-06-30', 'start_month' => 7, 'confirmed_by' => $actor->id, 'confirmed_at' => now(),
        ]);
        $siblingId = (int) DB::table('legal_entities')->insertGetId([
            'organization_id' => $org->id, 'name' => 'Separate reporting entity', 'code' => 'QA2',
            'legal_form' => 'SARL', 'country' => 'TG', 'currency' => 'EUR', 'pack_code' => 'TG',
            'fiscal_year_start_month' => 10, 'is_primary' => false, 'status' => 'active',
        ]);
        $url = "/work/{$org->slug}/finance/settings/reporting-rates";
        $data = ['entity' => $entity->id, 'rate_on' => '2027-07-14', 'quote_currency' => 'EUR',
            'rate' => '999999999999.999999999999', 'source_reference' => 'Synthetic source A'];
        $this->actingAs($ordinary)->get($url)->assertForbidden();
        $this->post($url, $data)->assertForbidden();
        $this->actingAs($finance)->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page->where('entity', null));
        $this->get($url.'?entity='.$foreign->id)->assertNotFound();
        $this->post($url, [...$data, 'entity' => $foreign->id])->assertNotFound();
        foreach (['9999999999999.1', '0.0000000000001', '0.000000000000', '1e6', '1,25', '-1', 1.45] as $invalid) {
            $this->post($url, [...$data, 'rate' => $invalid])->assertSessionHasErrors('rate');
        }
        $this->post($url, [...$data, 'rate_on' => '2027-02-30'])->assertSessionHasErrors('rate_on');
        $this->post($url, [...$data, 'rate_on' => '2027-07-15'])->assertSessionHasErrors('rate_on');
        $this->post($url, [...$data, 'quote_currency' => $entity->currency])->assertSessionHasErrors('quote_currency');
        $this->post($url, [...$data, 'base_currency' => 'EUR'])->assertSessionHasErrors('base_currency');

        $this->post($url, $data)->assertRedirect()->assertSessionHasNoErrors();
        $entry = DB::table('reporting_rate_entries')->where('organization_id', $org->id)->first();
        $original = DB::table('reporting_rate_versions')->where('organization_id', $org->id)->first();
        self::assertNotNull($entry);
        self::assertNotNull($original);
        self::assertSame($entity->currency, $entry->base_currency);
        self::assertSame('reporting_close', $entry->purpose);
        self::assertSame($data['rate'], $original->rate);
        $this->post($url, [...$data, 'rate' => '1'])->assertSessionHasErrors('quote_currency');
        $this->post($url, [...$data, 'rate_on' => '2027-06-30', 'rate' => '000000000002.03000'])->assertSessionHasNoErrors();
        $this->post($url, [...$data, 'quote_currency' => 'USD', 'rate' => '1.3'])->assertSessionHasNoErrors();
        $this->post($url, [...$data, 'entity' => $siblingId, 'quote_currency' => $entity->currency, 'rate' => '7'])->assertSessionHasNoErrors();
        $this->get($url."?entity=$siblingId&entry={$entry->id}")->assertNotFound();
        $this->get($url."?entity=$siblingId")->assertInertia(fn (Assert $page) => $page
            ->has('entries.data', 1)->where('entries.data.0.baseCurrency', 'EUR')->where('entries.data.0.quoteCurrency', $entity->currency)
            ->where('entries.data.0.latest.rate', '7'));

        $corr = "$url/entries/{$entry->id}/corrections";
        $replacement = ['entity' => $entity->id, 'expected_version_id' => $original->id, 'rate' => '0.000000000001', 'source_reference' => 'Synthetic source B'];
        $this->post($corr, [...$replacement, 'entity' => $siblingId])->assertNotFound();
        $this->post($corr, $replacement)->assertRedirect()->assertSessionHasNoErrors();
        $this->post($corr, [...$replacement, 'rate' => '1'])->assertSessionHasErrors('expected_version_id');
        $this->get($url."?entity={$entity->id}&entry={$entry->id}")->assertInertia(fn (Assert $page) => $page
            ->where('history.0.rate', '0.000000000001')->where('history.0.sourceReference', 'Synthetic source B')
            ->where('history.1.rate', '999999999999.999999999999')->where('history.1.sourceReference', 'Synthetic source A')
            ->where('historyCalendar.start', '2027-07-01'));
        $earlier = DB::table('reporting_rate_entries')->where('rate_on', '2027-06-30')->first();
        self::assertNotNull($earlier);
        $this->get($url."?entity={$entity->id}&entry={$earlier->id}")->assertInertia(fn (Assert $page) => $page
            ->where('history.0.rate', '2.03')->where('historyCalendar', null));
        $this->assertDatabaseCount('reporting_rate_entries', 4);
        $this->assertDatabaseCount('reporting_rate_versions', 5);
        $this->assertDatabaseHas('audit_events', ['organization_id' => $org->id, 'record_id' => $entry->id, 'action' => 'finance.reporting_rate.corrected']);
        $this->assertDatabaseCount('journal_entries', 0);
    }
}
