<?php

use App\Contracts\Sales\PipelineSummary;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Actions\GrantRoleAssignment;
use Modules\Access\Models\Role;
use Modules\Catalogue\Actions\AddOfferPrice;
use Modules\Catalogue\Actions\CreateOffer;
use Modules\Catalogue\Actions\CreateServiceGroup;
use Modules\Delivery\Models\Project;
use Modules\Marketing\Actions\CreateCampaign;
use Modules\Publishing\Models\Locale;
use Modules\Publishing\Models\Page;
use Modules\Publishing\Models\PageRoute;
use Modules\Publishing\Models\PageVersion;
use Modules\Publishing\Models\Question;
use Modules\Publishing\Models\Questionnaire;
use Modules\Publishing\Models\Site;
use Modules\Publishing\Models\SiteLocale;
use Modules\Sales\Actions\AcceptProposalAndSignContract;
use Modules\Sales\Actions\ConvertEnquiryToOpportunity;
use Modules\Sales\Actions\CreateProposal;
use Modules\Sales\Actions\MoveOpportunityStage;
use Modules\Sales\Models\Account;
use Modules\Sales\Models\Answer;
use Modules\Sales\Models\Contact;
use Modules\Sales\Models\Contract;
use Modules\Sales\Models\Enquiry;
use Modules\Sales\Models\FollowUp;
use Modules\Sales\Models\Opportunity;
use Modules\Sales\Models\PipelineStage;
use Modules\Sales\Models\Proposal;
use Modules\Sales\Models\StageHistory;

it('installs all 12 sales tables', function () {
    $tables = [
        'accounts',
        'contacts',
        'enquiries',
        'answers',
        'pipelines',
        'pipeline_stages',
        'opportunities',
        'stage_history',
        'follow_ups',
        'proposals',
        'proposal_lines',
        'contracts',
    ];

    foreach ($tables as $table) {
        expect(Schema::hasTable($table))->toBeTrue("Expected table [{$table}] to exist.");
    }
});

it('captures a public brief with answers, converts idempotently, tracks stage history, versions proposals, and signs one contract', function () {
    $founder = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($founder, 'Sales Studio', 'sales-studio', 'XOF');
    $actor = Membership::query()->where('organization_id', $org->id)->firstOrFail();

    // Prepare publishing questionnaire + campaign + catalogue offer
    $locale = Locale::create([
        'organization_id' => $org->id,
        'tag' => 'en',
        'direction' => 'ltr',
        'currency' => 'XOF',
        'timezone' => 'UTC',
        'decimal_mark' => '.',
        'group_mark' => ',',
        'precision_digits' => 0,
        'date_pattern' => 'YYYY-MM-DD',
        'percent_pattern' => '#%',
    ]);
    $site = Site::create([
        'organization_id' => $org->id,
        'hostname' => 'sales-studio.test',
        'default_locale_id' => $locale->id,
        'name' => 'Corporate Site',
        'contacts' => [],
        'social_links' => [],
    ]);
    SiteLocale::create([
        'organization_id' => $org->id,
        'site_id' => $site->id,
        'locale_id' => $locale->id,
        'enabled' => true,
    ]);
    $page = Page::create([
        'organization_id' => $org->id,
        'site_id' => $site->id,
        'kind' => 'page',
        'internal_name' => 'Contact',
        'template' => 'brief',
        'author_id' => $actor->id,
    ]);
    $route = PageRoute::create([
        'organization_id' => $org->id,
        'site_id' => $site->id,
        'page_id' => $page->id,
        'locale_id' => $locale->id,
        'path' => 'contact',
    ]);
    $version = PageVersion::create([
        'organization_id' => $org->id,
        'route_id' => $route->id,
        'revision' => 1,
        'title' => 'Contact',
        'description' => 'Tell us about your project',
        'status' => 'published',
        'author_id' => $actor->id,
    ]);
    $questionnaire = Questionnaire::create([
        'organization_id' => $org->id,
        'version_id' => $version->id,
        'title' => 'Project brief',
    ]);
    $question = Question::create([
        'organization_id' => $org->id,
        'questionnaire_id' => $questionnaire->id,
        'prompt' => 'Target launch quarter?',
        'kind' => 'text',
        'required' => false,
        'position' => 1,
    ]);

    $campaign = app(CreateCampaign::class)->handle($org, $actor, [
        'name' => 'Spring Web',
        'channel' => 'web',
        'owner_id' => $actor->id,
        'budget' => '100000',
        'currency' => 'XOF',
        'starts' => '2026-01-01',
        'ends' => '2026-12-31',
    ]);

    $group = app(CreateServiceGroup::class)->handle($org, $actor, [
        'code' => 'tech',
        'name' => 'Technology',
        'description' => 'Web and software',
        'strategy' => 'independent',
    ]);
    $offer = app(CreateOffer::class)->handle($org, $actor, [
        'group_id' => $group->id,
        'code' => 'portal',
        'name' => 'Client Portal Build',
        'description' => 'Delivered portal',
        'before_sale' => 'Scoping',
        'after_sale' => 'Support',
        'delivery_kind' => 'project',
    ]);
    app(AddOfferPrice::class)->handle($org, $actor, $offer, [
        'currency' => 'XOF',
        'amount' => '1200000.0000',
        'effective_from' => now()->subDay()->toDateString(),
        'effective_to' => null,
        'unit' => 'project',
    ]);

    // 1. Public brief submission (no auth, never grants org access)
    $this->postJson("/site/{$org->slug}/enquiries", [
        'site_id' => $site->id,
        'campaign_id' => $campaign->id,
        'sender' => 'Example Cooperative',
        'email' => 'nami@example.org',
        'needs' => 'Build an offline field reporting portal.',
        'answers' => [
            ['question_id' => $question->id, 'response' => 'Q3 2026'],
        ],
    ])->assertCreated();

    $enquiry = Enquiry::query()->where('organization_id', $org->id)->firstOrFail();
    expect($enquiry->status)->toBe('new');
    $initialSummary = app(PipelineSummary::class)->summary($org->id);
    expect($initialSummary->openLeads->count)->toBe(1)
        ->and($initialSummary->openLeads->total)->toBe(1)
        ->and($initialSummary->proposalsAwaitingDecision->total)->toBe(0);
    expect(Answer::query()->where('enquiry_id', $enquiry->id)->count())->toBe(1);
    expect(User::query()->where('email', 'nami@example.org')->exists())->toBeFalse();

    // 2. Idempotent conversion (re-running returns the exact same opportunity)
    $convert = app(ConvertEnquiryToOpportunity::class);
    $oppFirst = $convert->handle($org, $actor, $enquiry, [
        'account_id' => null,
        'account_name' => 'Example Cooperative',
        'stage_id' => null,
        'owner_id' => $actor->id,
        'title' => null,
        'outputs' => 'Mobile offline form + dashboard',
        'forecast' => '1200000',
        'currency' => 'XOF',
        'expected_close' => '2026-09-30',
    ]);

    $oppSecond = $convert->handle($org, $actor, $enquiry->refresh(), [
        'account_id' => null,
        'account_name' => 'Example Cooperative',
        'stage_id' => null,
        'owner_id' => $actor->id,
        'title' => null,
        'outputs' => null,
        'forecast' => '999999',
        'currency' => 'XOF',
        'expected_close' => null,
    ]);

    expect($oppSecond->id)->toBe($oppFirst->id);
    expect(Opportunity::query()->where('organization_id', $org->id)->count())->toBe(1);
    expect(Account::query()->where('organization_id', $org->id)->count())->toBe(1);
    expect(Contact::query()->where('organization_id', $org->id)->count())->toBe(1);
    expect($enquiry->refresh()->status)->toBe('converted');
    expect($oppFirst->needs)->toBe('Build an offline field reporting portal.');

    // 3. Stage movement closes previous stage_history row and opens a new one
    $discoveryStage = PipelineStage::query()
        ->where('organization_id', $org->id)
        ->where('name', 'Discovery')
        ->firstOrFail();

    app(MoveOpportunityStage::class)->handle($org, $actor, $oppFirst, $discoveryStage->id);
    $history = StageHistory::query()
        ->where('opportunity_id', $oppFirst->id)
        ->orderBy('id')
        ->get();

    expect($history)->toHaveCount(2);
    expect($history[0]->exited_at)->not->toBeNull();
    expect($history[1]->stage_id)->toBe($discoveryStage->id);
    expect($history[1]->exited_at)->toBeNull();

    // 4. Follow-ups via HTTP
    $this->actingAs($founder)
        ->post("/work/{$org->slug}/sales/opportunities/{$oppFirst->id}/follow-ups", [
            'assigned_to' => $actor->id,
            'due_at' => now()->addDay()->toIso8601String(),
            'subject' => 'Confirm field offline requirements',
        ])
        ->assertRedirect();

    $followUp = FollowUp::query()->where('opportunity_id', $oppFirst->id)->firstOrFail();
    $this->actingAs($founder)
        ->post("/work/{$org->slug}/sales/follow-ups/{$followUp->id}/complete", [
            'outcome' => 'Confirmed sync rules.',
        ])
        ->assertRedirect();
    expect($followUp->refresh()->completed_at)->not->toBeNull();

    // 5. Versioned proposals snapshotting active Catalogue price
    $createProposal = app(CreateProposal::class);
    $rev1 = $createProposal->handle($org, $actor, $oppFirst, [
        'reference' => 'PROP-COOP-01',
        'currency' => 'XOF',
        'status' => 'sent',
        'expires_on' => now()->addDays(30)->toDateString(),
        'terms' => '50/50 split',
        'lines' => [
            ['offer_id' => $offer->id, 'description' => null, 'quantity' => '1', 'unit_price' => null, 'tax_rate' => '18'],
        ],
    ]);

    $rev2 = $createProposal->handle($org, $actor, $oppFirst, [
        'reference' => 'PROP-COOP-01',
        'currency' => 'XOF',
        'status' => 'sent',
        'expires_on' => now()->addDays(30)->toDateString(),
        'terms' => '50/50 split updated',
        'lines' => [
            ['offer_id' => $offer->id, 'description' => 'Client Portal Build (Expanded)', 'quantity' => '2', 'unit_price' => null, 'tax_rate' => '18'],
        ],
    ]);

    expect($rev1->revision)->toBe(1);
    expect($rev2->revision)->toBe(2);
    expect($rev1->lines()->firstOrFail()->unit_price)->toBe('1200000.0000');

    // Rejects non-positive quantity and out-of-bounds tax rate
    expect(fn () => $createProposal->handle($org, $actor, $oppFirst, [
        'reference' => 'PROP-BAD',
        'currency' => 'XOF',
        'status' => 'draft',
        'expires_on' => now()->addDays(30)->toDateString(),
        'terms' => 'Invalid',
        'lines' => [
            ['offer_id' => null, 'description' => 'Bad qty', 'quantity' => '0', 'unit_price' => '100', 'tax_rate' => '18'],
        ],
    ]))->toThrow(ValidationException::class);

    // 6. Accept proposal -> signs single contract & moves opportunity to Won
    $accept = app(AcceptProposalAndSignContract::class);
    $contract1 = $accept->handle($org, $actor, $rev2, [
        'contract_reference' => null,
        'starts' => now()->toDateString(),
        'ends' => now()->addYear()->toDateString(),
        'agreement_id' => null,
    ]);
    $contract2 = $accept->handle($org, $actor, $rev2->refresh(), [
        'contract_reference' => null,
        'starts' => now()->toDateString(),
        'ends' => now()->addYear()->toDateString(),
        'agreement_id' => null,
    ]);

    expect($contract2->id)->toBe($contract1->id);
    $clientCode = Account::query()->where('organization_id', $org->id)->findOrFail($contract1->account_id)->short_code;
    expect(Project::query()->where('organization_id', $org->id)->where('contract_id', $contract1->id)->sole()->code)->toBe($clientCode.'-01');
    expect(Contract::query()->where('organization_id', $org->id)->count())->toBe(1);
    expect(Proposal::query()->findOrFail($rev2->id)->status)->toBe('accepted');
    expect($oppFirst->refresh()->stage->name)->toBe('Won');

    DB::enableQueryLog();
    try {
        $summary = app(PipelineSummary::class)->summary($org->id);
        $queryCount = count(DB::getQueryLog());
    } finally {
        DB::disableQueryLog();
    }
    expect($queryCount)->toBe(3)
        ->and($summary->openLeads->count)->toBe(0)
        ->and($summary->openLeads->total)->toBe(1)
        ->and($summary->wonLeads->count)->toBe(1)
        ->and($summary->wonLeads->total)->toBe(1)
        ->and($summary->proposalsAwaitingDecision->count)->toBe(1)
        ->and($summary->proposalsAwaitingDecision->total)->toBe(2);

    // Dashboard renders cleanly with all stats
    $this->actingAs($founder)
        ->get("/work/{$org->slug}/sales")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('sales/index')
            ->where('stats.signed_contracts', 1)
            ->where('stats.new_enquiries', 0)
        );
});

it('enforces cross-organisation isolation and Sales resource RBAC', function () {
    $founderA = User::factory()->create();
    $founderB = User::factory()->create();
    $memberA = User::factory()->create();

    $orgA = app(BootstrapOrganization::class)->handle($founderA, 'Org A Sales', 'org-a-sales', 'XOF');
    app(BootstrapOrganization::class)->handle($founderB, 'Org B Sales', 'org-b-sales', 'XOF');

    $founderAMember = Membership::query()->where('organization_id', $orgA->id)->firstOrFail();
    $viewerMember = Membership::create([
        'organization_id' => $orgA->id,
        'user_id' => $memberA->id,
        'status' => 'active',
    ]);
    $role = Role::query()->where('organization_id', $orgA->id)->where('code', 'member')->firstOrFail();
    app(GrantRoleAssignment::class)->handle($orgA, $founderAMember, [
        'member_id' => $viewerMember->id,
        'role_id' => $role->id,
        'starts' => now()->subMinute()->toDateTimeString(),
    ]);

    // Other org cannot access Org A sales
    $this->actingAs($founderB)
        ->get("/work/{$orgA->slug}/sales")
        ->assertNotFound();

    // Member without account creation authority cannot create accounts
    $this->actingAs($memberA)
        ->post("/work/{$orgA->slug}/sales/accounts", [
            'name' => 'Blocked Account',
            'kind' => 'client',
            'status' => 'prospect',
        ])
        ->assertForbidden();
});
