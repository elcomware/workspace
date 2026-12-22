<?php

namespace Tests\Feature\Workspace\Marketing;

use App\Contracts\Access\OrganizationProvisioning;
use App\Contracts\Sales\PageEnquiryAttribution;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Modules\Sales\Actions\CaptureEnquiry;
use Modules\Sales\Actions\ConvertEnquiryToOpportunity;
use Tests\TestCase;

final class WebsitePageResultsTest extends TestCase
{
    use RefreshDatabase;

    public function test_contact_results_count_verified_scope_and_only_show_bounded_recorded_hints(): void
    {
        $owner = User::factory()->create();
        $org = app(OrganizationProvisioning::class)->bootstrap($owner, 'Website QA', 'site-page-qa');
        $member = $org->memberships()->firstOrFail();
        $other = app(OrganizationProvisioning::class)->bootstrap(User::factory()->create(), 'Separate QA', 'other-site-page-qa');
        $record = fn ($tenant, $metadata, $email) => app(CaptureEnquiry::class)->handle($tenant, null, ['site_id' => null, 'contact_id' => null, 'campaign_id' => null, 'sender' => 'Synthetic', 'email' => $email.'@example.invalid', 'needs' => 'Synthetic', 'answers' => [], 'attribution' => $metadata]);
        $known = $record($org, ['page' => 'contact', 'language' => 'en', 'source_page' => 'services/identity'], 'known');
        $record($org, ['page' => 'contact', 'language' => 'fr'], 'direct');
        $record($org, ['page' => 'contact', 'language' => 'fr', 'source_page' => 'private@example.invalid?secret=1', 'referrer_origin' => 'https://private.example.invalid'], 'invalid');
        $record($org, ['page' => 'contact', 'language' => 'en', 'source_page' => 'offers/unverified'], 'raw-offer');
        $record($org, ['page' => 'contact', 'language' => 'en', 'source_page' => 'offers/bad-marker', 'source_language' => 'en', 'source_offer_id' => '123'], 'raw-marker');
        $record($org, ['page' => 'other', 'language' => 'en', 'source_page' => 'services/identity'], 'other');
        $record($org, ['page' => 'contact', 'language' => 'zz', 'source_page' => 'services/identity'], 'language');
        $record($org, null, 'old');
        $record($other, ['page' => 'contact', 'language' => 'en', 'source_page' => 'services/identity'], 'foreign');
        app(ConvertEnquiryToOpportunity::class)->handle($org, $member, $known, ['account_id' => null, 'account_name' => 'Synthetic account', 'stage_id' => null, 'owner_id' => null, 'title' => 'Synthetic opportunity', 'outputs' => null, 'forecast' => 0, 'currency' => null, 'expected_close' => null]);
        $this->assertSame([
            ['page' => 'services/identity', 'enquiries' => 1, 'opportunities' => 1],
            ['page' => null, 'enquiries' => 4, 'opportunities' => 0],
        ], app(PageEnquiryAttribution::class)->contactSources($org->id));
        $url = '/work/'.$org->slug.'/marketing';
        $this->actingAs($owner)->get($url)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->has('pageResults', 2)->where('pageResults.0.page', 'services/identity')->where('pageResults.1.page', null));
        $ordinary = User::factory()->create();
        Membership::create(['organization_id' => $org->id, 'user_id' => $ordinary->id, 'status' => 'active']);
        $this->actingAs($ordinary)->get($url)->assertInertia(fn (AssertableInertia $p) => $p->where('pageResults', null));
    }
}
