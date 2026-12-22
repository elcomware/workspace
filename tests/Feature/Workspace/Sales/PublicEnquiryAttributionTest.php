<?php

namespace Tests\Feature\Workspace\Sales;

use App\Contracts\Access\OrganizationProvisioning;
use App\Contracts\Sales\CampaignAttribution;
use App\Contracts\Sales\PageEnquiryAttribution;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Modules\Access\Models\AuditEvent;
use Modules\Catalogue\Actions\CreateOffer;
use Modules\Catalogue\Actions\CreateServiceGroup;
use Modules\Catalogue\Models\Offer;
use Modules\Marketing\Actions\CreateCampaign;
use Modules\Marketing\Models\Campaign;
use Modules\Publishing\Models\Locale;
use Modules\Publishing\Models\Site;
use Modules\Sales\Actions\CaptureEnquiry;
use Modules\Sales\Models\Enquiry;
use Tests\TestCase;

final class PublicEnquiryAttributionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 6, 10));
        config(['app.public_site_organization' => 'enquiry-website']);
    }

    public function test_real_brief_attributes_only_eligible_campaign_and_public_catalogue_offers_and_retries_once(): void
    {
        [$owner, $org, $actor] = $this->fixture('enquiry-website');
        [, $foreignOrg, $foreignActor] = $this->fixture('enquiry-foreign');
        $site = $this->site($org, 'first-public.example', 'Z primary site');
        $this->site($org, 'second-public.example', 'A different site');
        $public = $this->offer($org, $actor, 'offer_technology', true, true);
        $this->offer($org, $actor, 'not-public', true, false);
        $this->offer($org, $actor, 'disabled', false, true);
        $this->offer($foreignOrg, $foreignActor, 'foreign-offer', true, true);
        $campaign = $this->campaign($org, $actor, 'ready');
        $link = "/work/{$org->slug}/marketing/campaigns/{$campaign->id}/enquiry-link";
        $attached = $this->actingAs($owner)->postJson($link, ['locale' => 'fr'])->assertOk();
        $path = $attached->json('path');
        $this->assertIsString($path);
        $this->assertStringStartsWith('/fr/contact?campaign=', $path);
        $code = substr($path, strlen('/fr/contact?campaign='));
        $this->assertTrue(Str::isUuid($code, 4));
        $this->postJson($link, ['locale' => 'en'])->assertOk()->assertJsonPath('path', '/en/contact?campaign='.$code);
        $this->assertSame(1, AuditEvent::query()->where('action', 'marketing.campaign.enquiry_link_enabled')->count());
        $this->app['auth']->forgetGuards();

        $form = [
            'id' => (string) Str::uuid(), 'name' => 'Fictional caller', 'contact' => '+228 91 11 22 33',
            'preferred' => 'whatsapp', 'organisation' => 'Synthetic School', 'objective' => 'Fictional project scope',
            'service' => 'technology', 'goal' => 'new-site', 'timeframe' => 'flexible', 'budget' => 'unsure',
            'offerIds' => ['offer-technology', 'not-public', 'disabled', 'foreign-offer', (string) $public->id, 'offer-technology'],
            'campaignCode' => $code, 'campaign_id' => 9999, 'site_id' => 9999, 'language' => 'en',
            'sourcePage' => 'services/technology', 'utmSource' => 'Partner_One', 'utmMedium' => 'referral', 'utmCampaign' => 'June-Launch',
            'referrerOrigin' => 'https://first.example:443/private/customer?email=client@example.net#history',
            'ip' => '192.0.2.47',
        ];
        $accepted = $this->postJson('/fr/contact', $form)->assertCreated()->assertExactJson(['received' => true]);
        $this->assertStringContainsString('no-store', (string) $accepted->headers->get('Cache-Control'));
        $enquiry = Enquiry::query()->where('organization_id', $org->id)->sole();
        $this->assertSame($campaign->id, $enquiry->campaign_id);
        $this->assertSame($site->id, $enquiry->site_id);
        $this->assertSame('Synthetic School', $enquiry->organisation);
        $this->assertSame('+228 91 11 22 33', $enquiry->phone);
        $this->assertNull($enquiry->email);
        $this->assertSame('whatsapp', $enquiry->channel);
        $this->assertSame('Fictional project scope', $enquiry->needs);
        $this->assertSame([
            'language' => 'fr', 'page' => 'contact', 'source_page' => 'services/technology',
            'utm_source' => 'partner_one', 'utm_medium' => 'referral', 'utm_campaign' => 'june-launch',
            'referrer_origin' => 'https://first.example',
        ], $this->orderedTracking($enquiry));
        $this->assertSame([$public->id], $enquiry->brief['offers'] ?? null);
        $this->assertSame('technology', $enquiry->brief['service'] ?? null);
        $this->assertArrayNotHasKey('public_request_digest', $enquiry->toArray());
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/D', (string) $enquiry->public_request_digest);
        $this->assertFalse(User::query()->where('name', 'Fictional caller')->exists());
        $this->assertSame(1, app(CampaignAttribution::class)->byCampaign($org->id)[$campaign->id]->enquiries);

        $campaign->forceFill(['status' => 'complete'])->save();
        $public->forceFill(['active' => false])->save();
        $this->postJson('/fr/contact', $form)->assertCreated()->assertExactJson(['received' => true]);
        $this->postJson('/fr/contact', array_replace($form, ['objective' => 'Different immutable payload']))
            ->assertConflict()->assertExactJson(['received' => false]);
        $this->assertSame(1, Enquiry::query()->where('organization_id', $org->id)->count());
        $this->assertSame(1, AuditEvent::query()->where('action', 'sales.enquiry.submitted_publicly')->count());
        $this->assertSame($campaign->id, $enquiry->refresh()->campaign_id);
        $this->assertSame([$public->id], $enquiry->brief['offers'] ?? null);
    }

    public function test_unknown_foreign_future_expired_planned_codes_and_numbers_have_neutral_fallback(): void
    {
        [$owner, $org, $actor] = $this->fixture('enquiry-website');
        [, $foreignOrg, $foreignActor] = $this->fixture('enquiry-other');
        $reader = User::factory()->create();
        app(OrganizationProvisioning::class)->addMember($org, $reader, $reader->name, 'member', $actor);
        $ready = $this->campaign($org, $actor, 'ready', (string) Str::uuid());
        $foreign = $this->campaign($foreignOrg, $foreignActor, 'ready', (string) Str::uuid());
        $future = $this->campaign($org, $actor, 'ready', (string) Str::uuid(), '2026-06-11', null);
        $expired = $this->campaign($org, $actor, 'ready', (string) Str::uuid(), '2026-06-01', '2026-06-09');
        $planned = $this->campaign($org, $actor, 'planned', (string) Str::uuid());
        $this->actingAs($reader)->postJson("/work/{$org->slug}/marketing/campaigns/{$ready->id}/enquiry-link", ['locale' => 'en'])->assertForbidden();
        $this->actingAs($owner)->postJson("/work/{$org->slug}/marketing/campaigns/{$foreign->id}/enquiry-link", ['locale' => 'en'])->assertNotFound();
        $this->postJson("/work/{$org->slug}/marketing/campaigns/{$future->id}/enquiry-link", ['locale' => 'en'])->assertUnprocessable();
        $this->app['auth']->forgetGuards();

        $codes = [(string) Str::uuid(), $foreign->public_enquiry_code, $future->public_enquiry_code, $expired->public_enquiry_code, $planned->public_enquiry_code, (string) $ready->id];
        foreach ($codes as $code) {
            $this->postJson('/en/contact', [
                'name' => 'Fictional visitor', 'contact' => 'sample@example.net', 'objective' => 'Test public enquiry',
                'campaignCode' => $code, 'campaign_id' => $ready->id,
                'sourcePage' => 'services/technology?personal=1', 'utmSource' => 'sample@example.net',
                'utmMedium' => str_repeat('A', 1024), 'referrerOrigin' => 'https://192.0.2.1/path?secret=1',
            ])->assertCreated()->assertExactJson(['received' => true]);
        }
        $this->assertSame(count($codes), Enquiry::query()->where('organization_id', $org->id)->whereNull('campaign_id')->count());
        foreach (Enquiry::all() as $enquiry) {
            $this->assertSame(['language' => 'en', 'page' => 'contact'], $this->orderedTracking($enquiry));
        }

        $generic = "/site/{$org->slug}/enquiries";
        $payload = ['sender' => 'Fictional visitor', 'email' => 'sample@example.net', 'needs' => 'Existing public questionnaire'];
        $this->postJson($generic, $payload + ['campaign_id' => $ready->id])->assertCreated()->assertExactJson(['received' => true]);
        $this->assertNull(Enquiry::query()->latest('id')->firstOrFail()->campaign_id);
        $this->postJson($generic, $payload + ['campaignCode' => $ready->public_enquiry_code])->assertCreated()->assertExactJson(['received' => true]);
        $this->assertSame($ready->id, Enquiry::query()->latest('id')->firstOrFail()->campaign_id);

        // The internal office action still accepts its authorized workspace campaign selector.
        $manual = app(CaptureEnquiry::class)->handle($org, $actor, [
            'site_id' => null, 'contact_id' => null, 'campaign_id' => $planned->id, 'sender' => 'Fictional office entry',
            'email' => null, 'needs' => 'Captured by staff', 'answers' => [],
        ]);
        $this->assertSame($planned->id, $manual->campaign_id);
        $this->assertNull($manual->attribution);
        $this->assertNull($manual->public_request_id);
    }

    public function test_verified_offer_page_hints_are_language_scoped_and_retries_preserve_valid_history_after_retirement(): void
    {
        [, $org, $actor] = $this->fixture('enquiry-website');
        [, $other, $otherActor] = $this->fixture('source-foreign');
        $offer = $this->offer($org, $actor, 'source_offer', true, true);
        $offer->forceFill(['published_content' => ['en' => ['title' => 'English offer'], 'fr' => ['title' => 'Offre française']]])->save();
        $english = $this->offer($org, $actor, 'english_only', true, true);
        $english->forceFill(['published_content' => ['en' => ['title' => 'English only'], 'fr' => ['title' => '']]])->save();
        $foreign = $this->offer($other, $otherActor, 'foreign_only', true, true);
        $foreign->forceFill(['published_content' => ['en' => ['title' => 'Foreign offer'], 'fr' => ['title' => 'Autre offre']]])->save();
        $form = ['id' => (string) Str::uuid(), 'name' => 'Synthetic client', 'contact' => 'source@example.org', 'objective' => 'Synthetic legitimate enquiry', 'sourcePage' => 'offers/source-offer', 'sourceLanguage' => 'fr', 'offerIds' => ['source-offer']];
        $this->postJson('/en/contact', $form)->assertCreated();
        $record = Enquiry::query()->where('organization_id', $org->id)->where('email', 'source@example.org')->sole();
        $this->assertSame('offers/source-offer', $record->attribution['source_page'] ?? null);
        $this->assertSame('fr', $record->attribution['source_language'] ?? null);
        $this->assertSame($offer->id, $record->attribution['source_offer_id'] ?? null);
        $this->assertSame([$offer->id], $record->brief['offers']);
        $offer->forceFill(['active' => false])->save();
        $this->postJson('/en/contact', $form)->assertCreated();
        $this->postJson('/en/contact', array_replace($form, ['objective' => 'Different payload']))->assertConflict();
        $this->assertSame($offer->id, $record->refresh()->attribution['source_offer_id']);
        $this->assertSame([$offer->id], $record->brief['offers']);
        foreach ([['source-offer', 'fr'], ['foreign-only', 'en'], ['english-only', 'fr'], ['unsafe_path', 'en'], ['english-only', 'es'], ['english-only', null]] as $i => [$alias, $language]) {
            $email = 'neutral-'.$i.'@example.org';
            $this->postJson('/en/contact', array_replace($form, ['id' => (string) Str::uuid(), 'contact' => $email, 'sourcePage' => 'offers/'.$alias, 'sourceLanguage' => $language, 'source_offer_id' => $english->id, 'offerIds' => [$alias]]))->assertCreated();
            $saved = Enquiry::query()->where('organization_id', $org->id)->where('email', $email)->sole();
            $this->assertSame('Synthetic legitimate enquiry', $saved->needs);
            $this->assertArrayNotHasKey('source_page', $saved->attribution);
            $this->assertArrayNotHasKey('source_offer_id', $saved->attribution);
        }
        $this->postJson('/fr/contact', array_replace($form, ['id' => (string) Str::uuid(), 'contact' => 'english-source@example.org', 'sourcePage' => 'offers/english-only', 'sourceLanguage' => 'en', 'offerIds' => ['english-only']]))->assertCreated();
        $this->assertSame([
            ['page' => 'offers/english-only', 'enquiries' => 1, 'opportunities' => 0],
            ['page' => 'offers/source-offer', 'enquiries' => 1, 'opportunities' => 0],
            ['page' => null, 'enquiries' => 6, 'opportunities' => 0],
        ], app(PageEnquiryAttribution::class)->contactSources($org->id));
    }

    /** @return array<string, mixed> */
    private function orderedTracking(Enquiry $enquiry): array
    {
        $order = ['language', 'page', 'source_page', 'utm_source', 'utm_medium', 'utm_campaign', 'referrer_origin'];
        $tracking = $enquiry->attribution ?? [];

        return array_intersect_key(array_replace(array_fill_keys($order, null), $tracking), $tracking);
    }

    /** @return array{User, Organization, Membership} */
    private function fixture(string $slug): array
    {
        $owner = User::factory()->create();
        $org = app(OrganizationProvisioning::class)->bootstrap($owner, 'Synthetic enquiries', $slug);
        $actor = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->firstOrFail();

        return [$owner, $org, $actor];
    }

    private function campaign(Organization $org, Membership $actor, string $status, ?string $code = null, string $starts = '2026-06-10', ?string $ends = '2026-06-10'): Campaign
    {
        $campaign = app(CreateCampaign::class)->handle($org, $actor, [
            'name' => 'Synthetic campaign', 'channel' => 'web', 'owner_id' => $actor->id,
            'budget' => '0', 'currency' => 'XOF', 'starts' => $starts, 'ends' => $ends,
        ]);
        $campaign->forceFill(['status' => $status, 'public_enquiry_code' => $code])->save();

        return $campaign;
    }

    private function site(Organization $org, string $host, string $name): Site
    {
        $locale = Locale::query()->firstOrCreate(['organization_id' => $org->id, 'tag' => 'en'], [
            'direction' => 'ltr', 'currency' => 'XOF', 'timezone' => 'UTC', 'decimal_mark' => '.',
            'group_mark' => ',', 'precision_digits' => 0, 'date_pattern' => 'YYYY-MM-DD', 'percent_pattern' => '#%',
        ]);

        return Site::query()->create([
            'organization_id' => $org->id, 'hostname' => $host, 'default_locale_id' => $locale->id, 'name' => $name,
            'contacts' => [], 'social_links' => [],
        ]);
    }

    private function offer(Organization $org, Membership $actor, string $code, bool $active, bool $published): Offer
    {
        $group = app(CreateServiceGroup::class)->handle($org, $actor, ['code' => $code, 'name' => 'Synthetic group '.$code, 'description' => '&', 'strategy' => 'independent']);
        $offer = app(CreateOffer::class)->handle($org, $actor, [
            'group_id' => $group->id, 'code' => $code, 'name' => 'Synthetic '.$code, 'description' => 'Test only', 'before_sale' => '', 'after_sale' => '',
            'delivery_kind' => 'project',
        ]);
        $offer->forceFill(['active' => $active, 'published_content' => $published ? ['title' => 'Synthetic listing'] : null])->save();

        return $offer;
    }
}
