<?php

namespace Tests\Feature\Workspace\Marketing;

use App\Contracts\Access\OrganizationProvisioning;
use App\Contracts\Sales\CampaignAttribution;
use App\Contracts\Sales\NullCampaignAttribution;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Modules\Access\Actions\GrantRoleAssignment;
use Modules\Access\Models\Role;
use Modules\Marketing\Actions\CreateCampaign;
use Modules\Sales\Actions\CaptureEnquiry;
use Modules\Sales\Actions\ConvertEnquiryToOpportunity;
use Tests\TestCase;

final class CampaignSignedResultsTest extends TestCase
{
    use RefreshDatabase;

    public function test_signed_campaign_proposal_values_are_exact_currency_scoped_and_authorized(): void
    {
        [$org, $owner, $campaign] = $this->fixture('attributed');
        [$foreign, $other, $foreignCampaign] = $this->fixture('foreign-attributed');
        [$xop, $xaccount] = $this->opportunity($org, $owner, $campaign, 'xof');
        [$uop, $uaccount] = $this->opportunity($org, $owner, $campaign, 'usd');
        [$eop, $eaccount] = $this->opportunity($org, $owner, $campaign, 'empty-lines');
        [$outside, $outsideAccount] = $this->opportunity($foreign, $other, $foreignCampaign, 'foreign');
        $this->contract($org, $xop, $xaccount, 'XOF', 'A', true, [['2.000000', '12.3456'], ['0.500000', '10.0000']]);
        $this->contract($org, $uop, $uaccount, 'USD', 'B', true, [['1', '100.0100']]);
        $this->contract($org, $eop, $eaccount, 'EUR', 'C', true, []);
        $this->contract($org, $xop, $xaccount, 'XOF', 'D', false, [['1', '999']]);
        $this->contract($foreign, $outside, $outsideAccount, 'XOF', 'FOREIGN', true, [['1', '999']]);
        $existing = DB::table('opportunities')->where('id', $xop)->first();
        $direct = DB::table('opportunities')->insertGetId(['organization_id' => $org->id, 'account_id' => $xaccount, 'contact_id' => $existing->contact_id, 'stage_id' => $existing->stage_id, 'owner_id' => $owner->id, 'title' => 'Direct opportunity', 'needs' => '', 'outputs' => '', 'forecast' => 0, 'currency' => 'XOF']);
        $this->contract($org, (int) $direct, $xaccount, 'XOF', 'DIRECT', true, [['1', '9999']]);
        $this->assertSame([$campaign => 3], app(CampaignAttribution::class)->proposalEnquiriesByCampaign($org->id));
        $results = app(CampaignAttribution::class)->signedByCampaign($org->id);
        $this->assertSame([$campaign], array_keys($results));
        $rows = $results[$campaign];
        $this->assertSame(['EUR', 'USD', 'XOF'], array_column($rows, 'currency'));
        $this->assertSame([1, 1, 1], array_column($rows, 'contracts'));
        $this->assertNull($rows[0]['value']);
        if (DB::connection()->getDriverName() === 'pgsql') {
            $this->assertSame('100.0100000000', $rows[1]['value']);
            $this->assertSame('29.6912000000', $rows[2]['value']);
        } else {
            $this->assertSame([null, null, null], array_column($rows, 'value'));
        }
        $url = '/work/'.$org->slug.'/marketing';
        $this->actingAs(User::findOrFail($owner->user_id))->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('canSeeSignedResults', true)->has('campaigns.0.signed_results', 3));
        $user = User::factory()->create();
        $reader = Membership::create(['organization_id' => $org->id, 'user_id' => $user->id, 'status' => 'active']);
        $role = Role::query()->where('organization_id', $org->id)->where('code', 'cms_editor')->firstOrFail();
        app(GrantRoleAssignment::class)->handle($org, $owner, ['member_id' => $reader->id, 'role_id' => $role->id]);
        $this->actingAs($user)->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('canSeeSignedResults', false)->where('campaigns.0.signed_results', null)->where('campaigns.0.enquiries_count', 3));
        $this->actingAs(User::findOrFail($other->user_id))->get($url)->assertNotFound();
    }

    public function test_campaign_proposal_progress_counts_each_enquiry_once_without_customer_details(): void
    {
        [$org, $owner, $campaign] = $this->fixture('proposal-progress');
        [$foreign, $other, $foreignCampaign] = $this->fixture('other-progress');
        [$one] = $this->opportunity($org, $owner, $campaign, 'first');
        [$two] = $this->opportunity($org, $owner, $campaign, 'second');
        $this->opportunity($org, $owner, $campaign, 'unproposed');
        [$outside] = $this->opportunity($foreign, $other, $foreignCampaign, 'outside');
        foreach ([[$org->id, $one, 'H1', 1, 'draft'], [$org->id, $one, 'H2', 2, 'sent'], [$org->id, $two, 'H3', 1, 'rejected'], [$foreign->id, $outside, 'H4', 1, 'draft']] as [$tenant, $opportunity, $reference, $revision, $status]) {
            DB::table('proposals')->insert(['organization_id' => $tenant, 'opportunity_id' => $opportunity, 'reference' => $reference, 'revision' => $revision, 'currency' => 'XOF', 'status' => $status, 'expires_on' => '2029-12-31', 'terms' => '']);
        }
        $empty = app(CreateCampaign::class)->handle($org, $owner, ['name' => 'Empty programme', 'channel' => 'web', 'budget' => '0', 'currency' => 'XOF', 'ends' => null, 'owner_id' => $owner->id, 'starts' => '2026-06-01']);
        $url = '/work/'.$org->slug.'/marketing';
        $this->actingAs(User::findOrFail($owner->user_id))->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('campaigns.0.id', $campaign)
            ->where('campaigns.0.enquiries_count', 3)
            ->where('campaigns.0.proposal_enquiries_count', 2)
            ->where('campaigns.1.id', $empty->id)
            ->where('campaigns.1.proposal_enquiries_count', 0));
        $user = User::factory()->create();
        $reader = Membership::create(['organization_id' => $org->id, 'user_id' => $user->id, 'status' => 'active']);
        $role = Role::query()->where('organization_id', $org->id)->where('code', 'cms_editor')->firstOrFail();
        app(GrantRoleAssignment::class)->handle($org, $owner, ['member_id' => $reader->id, 'role_id' => $role->id]);
        $this->actingAs($user)->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('campaigns.0.proposal_enquiries_count', null)
            ->where('campaigns.0.enquiries_count', 3));
        $this->actingAs(User::findOrFail($other->user_id))->get($url)->assertNotFound();
        $this->app->instance(CampaignAttribution::class, new NullCampaignAttribution);
        $this->actingAs(User::findOrFail($owner->user_id))->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('attributionAvailable', false)->where('campaigns.0.proposal_enquiries_count', null));
    }

    /** @return array{Organization,Membership,int} */
    private function fixture(string $slug): array
    {
        $org = app(OrganizationProvisioning::class)->bootstrap(User::factory()->create(), 'Synthetic campaign', $slug);
        $owner = Membership::query()->where('organization_id', $org->id)->firstOrFail();
        $campaign = app(CreateCampaign::class)->handle($org, $owner, ['name' => 'Synthetic programme', 'channel' => 'web', 'budget' => '0', 'currency' => 'XOF', 'ends' => null, 'owner_id' => $owner->id, 'starts' => '2026-06-02']);

        return [$org, $owner, $campaign->id];
    }

    /** @return array{int,int} */
    private function opportunity(Organization $org, Membership $owner, int $campaign, string $name): array
    {
        $enquiry = app(CaptureEnquiry::class)->handle($org, null, ['site_id' => null, 'contact_id' => null, 'sender' => 'Synthetic visitor', 'needs' => 'Synthetic', 'answers' => [], 'email' => $name.'@example.invalid', 'campaign_id' => $campaign]);
        $opportunity = app(ConvertEnquiryToOpportunity::class)->handle($org, $owner, $enquiry, ['account_id' => null, 'account_name' => 'Synthetic '.$name, 'stage_id' => null, 'owner_id' => null, 'title' => 'Synthetic opportunity', 'outputs' => null, 'forecast' => 0, 'currency' => null, 'expected_close' => null]);

        return [$opportunity->id, $opportunity->account_id];
    }

    /** @param list<array{string,string}> $lines */
    private function contract(Organization $org, int $opportunity, int $account, string $currency, string $ref, bool $signed, array $lines): void
    {
        $proposal = DB::table('proposals')->insertGetId(['organization_id' => $org->id, 'opportunity_id' => $opportunity, 'reference' => 'PROP-'.$ref, 'revision' => 1, 'currency' => $currency, 'status' => $signed ? 'accepted' : 'sent', 'expires_on' => '2029-12-31', 'terms' => '']);
        foreach ($lines as $position => [$qty,$price]) {
            DB::table('proposal_lines')->insert(['organization_id' => $org->id, 'proposal_id' => $proposal, 'description' => 'Synthetic quote', 'quantity' => $qty, 'unit_price' => $price, 'tax_rate' => 0, 'position' => $position + 1]);
        }
        DB::table('contracts')->insert(['organization_id' => $org->id, 'account_id' => $account, 'proposal_id' => $proposal, 'reference' => 'CON-'.$ref, 'starts' => '2026-06-01', 'signed_at' => $signed ? '2026-06-12 12:00:00' : null]);
    }
}
