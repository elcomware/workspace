<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Sales\Actions\CreateProposal;
use Modules\Sales\Actions\EnsureDefaultPipeline;
use Modules\Sales\Models\Account;
use Modules\Sales\Models\Enquiry;
use Modules\Sales\Models\Opportunity;
use Modules\Sales\Models\PipelineStage;
use Modules\Sales\Models\Proposal;
use Tests\TestCase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\postJson;

uses(TestCase::class, RefreshDatabase::class);

it('accepts only opportunity-owned references on both proposal routes without changing historic global revisions', function () {
    $founder = User::factory()->create();
    $org = app(OrganizationProvisioning::class)->bootstrap($founder, 'Proposal scope', 'proposal-scope');
    $foreign = app(OrganizationProvisioning::class)->bootstrap(User::factory()->create(), 'Foreign scope', 'foreign-scope');
    $actor = Membership::query()->where('organization_id', $org->id)->sole();
    $foreignActor = Membership::query()->where('organization_id', $foreign->id)->sole();
    $makeOpportunity = function ($organization, $owner): Opportunity {
        $account = Account::create(['organization_id' => $organization->id, 'name' => 'Customer', 'kind' => 'organisation', 'status' => 'active']);
        app(EnsureDefaultPipeline::class)->handle($organization);
        $stage = PipelineStage::query()->where('organization_id', $organization->id)->firstOrFail();

        return Opportunity::create([
            'organization_id' => $organization->id, 'account_id' => $account->id, 'stage_id' => $stage->id,
            'owner_id' => $owner->id, 'title' => 'Work', 'needs' => '', 'outputs' => '', 'forecast' => '0', 'currency' => 'XOF',
        ]);
    };
    $one = $makeOpportunity($org, $actor);
    $two = $makeOpportunity($org, $actor);
    $three = $makeOpportunity($foreign, $foreignActor);
    $data = [
        'currency' => 'XOF', 'status' => 'draft', 'expires_on' => today()->addMonth()->toDateString(), 'terms' => 'Terms',
        'lines' => [['offer_id' => null, 'description' => 'Deliverable', 'quantity' => 1, 'unit_price' => 100, 'tax_rate' => 0]],
    ];
    $action = app(CreateProposal::class);
    $own = $action->handle($org, $actor, $one, ['reference' => 'PROP-HISTORIC'] + $data);
    $historic = $action->handle($org, $actor, $two, ['reference' => $own->reference] + $data);
    $other = $action->handle($org, $actor, $two, ['reference' => 'PROP-OTHER'] + $data);
    $outside = $action->handle($foreign, $foreignActor, $three, ['reference' => 'PROP-FOREIGN'] + $data);

    actingAs($founder);
    $base = '/work/proposal-scope/sales';
    $legacy = $base.'/opportunities/'.$one->id.'/proposals';
    $lead = $base.'/leads/o'.$one->id.'/proposals';
    $payload = ['title' => 'Proposal', 'share' => false] + $data;
    $messages = [];
    foreach ([$legacy, $lead] as $route) {
        foreach ([$other->reference, $outside->reference, 'PROP-UNKNOWN'] as $invalid) {
            $response = postJson($route, ['reference' => $invalid] + $payload)->assertUnprocessable()->assertJsonValidationErrors('reference');
            $messages[] = $response->json('errors.reference.0');
        }
    }
    postJson($base.'/leads', ['name' => 'New customer', 'organisation' => 'New account', 'preferred' => 'email', 'contact' => 'new@example.com', 'objective' => 'New work', 'service' => 'identity', 'goal' => 'launch', 'timeframe' => 'soon', 'source' => 'Direct', 'owner_id' => $actor->id])->assertRedirect();
    $enquiry = Enquiry::query()->where('organization_id', $org->id)->sole();
    postJson($base.'/leads/e'.$enquiry->id.'/proposals', ['reference' => $other->reference] + $payload)->assertUnprocessable()->assertJsonValidationErrors('reference');
    expect(Opportunity::query()->where('organization_id', $org->id)->where('enquiry_id', $enquiry->id)->exists())->toBeFalse();
    postJson($base.'/opportunities/'.$three->id.'/proposals', $payload)->assertNotFound();
    postJson($base.'/leads/o'.$three->id.'/proposals', $payload)->assertNotFound();
    expect(array_unique($messages))->toHaveCount(1)
        ->and(Proposal::count())->toBe(4)
        ->and($other->refresh()->status)->toBe('draft')
        ->and($outside->refresh()->status)->toBe('draft');

    postJson($legacy, ['reference' => ' prop-historic '] + $payload)->assertRedirect();
    expect(Proposal::query()->where('organization_id', $org->id)->where('reference', $own->reference)->max('revision'))->toBe(3);
    postJson($lead, ['reference' => $own->reference] + $payload)->assertRedirect();
    expect($own->refresh()->status)->toBe('superseded')
        ->and($historic->refresh()->status)->toBe('draft')
        ->and($other->refresh()->status)->toBe('draft')
        ->and($outside->refresh()->status)->toBe('draft')
        ->and(Proposal::query()->where('organization_id', $org->id)->where('reference', $own->reference)->orderBy('revision')->pluck('status')->all())->toBe(['superseded', 'draft', 'superseded', 'draft']);
    foreach ([$legacy, $lead] as $route) {
        postJson($route, ['reference' => ' '] + $payload)->assertRedirect();
    }
    expect(Proposal::query()->where('opportunity_id', $one->id)->where('reference', '!=', $own->reference)->pluck('revision')->all())->toBe([1, 1]);
});
