<?php

use App\Models\Membership;
use App\Models\User;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Sales\Actions\CreateProposal;
use Modules\Sales\Actions\EnsureDefaultPipeline;
use Modules\Sales\Models\Account;
use Modules\Sales\Models\Opportunity;
use Modules\Sales\Models\PipelineStage;
use Modules\Sales\Models\Proposal;

it('allocates proposal revisions per organisation and reference, not per opportunity', function (): void {
    $founder = User::factory()->create();
    $organisation = app(BootstrapOrganization::class)->handle($founder, 'Revision Studio', 'revision-studio', 'XOF');
    $actor = Membership::query()->where('organization_id', $organisation->id)->firstOrFail();
    $account = Account::create([
        'organization_id' => $organisation->id,
        'name' => 'Revision customer',
        'kind' => 'organisation',
        'status' => 'active',
    ]);
    app(EnsureDefaultPipeline::class)->handle($organisation);
    $stage = PipelineStage::query()->where('organization_id', $organisation->id)->firstOrFail();
    $opportunity = [
        'organization_id' => $organisation->id,
        'account_id' => $account->id,
        'stage_id' => $stage->id,
        'owner_id' => $actor->id,
        'title' => 'Revision work',
        'needs' => '',
        'outputs' => '',
        'forecast' => '0',
        'currency' => 'XOF',
    ];
    $original = Opportunity::create($opportunity);
    $other = Opportunity::create($opportunity);
    $create = app(CreateProposal::class);
    $data = [
        'currency' => 'XOF',
        'status' => 'draft',
        'expires_on' => now()->addMonth()->toDateString(),
        'terms' => '',
        'lines' => [
            ['offer_id' => null, 'description' => 'Deliverable', 'quantity' => '1', 'unit_price' => '123.4500', 'tax_rate' => '0'],
        ],
    ];

    $first = $create->handle($organisation, $actor, $original, $data);
    $second = $create->handle($organisation, $actor, $other, ['reference' => $first->reference] + $data);
    $third = $create->handle($organisation, $actor, $original, ['reference' => $first->reference] + $data);
    $separate = $create->handle($organisation, $actor, $other, $data);

    expect($first->reference)->not->toBe($separate->reference)
        ->and($third->opportunity_id)->toBe($original->id)
        ->and($second->opportunity_id)->toBe($other->id)
        ->and($separate->revision)->toBe(1)
        ->and(Proposal::query()->where('organization_id', $organisation->id)->where('reference', $first->reference)->orderBy('revision')->pluck('revision')->all())->toBe([1, 2, 3]);
});
