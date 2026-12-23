<?php

use App\Models\Membership;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Performance\Actions\CreateQuestionnaireCycle;
use Modules\Performance\Actions\PublishQuestionnaireScoringPolicy;
use Modules\Performance\Actions\PublishReviewTemplate;
use Modules\Performance\Actions\SaveReviewTemplateDraft;

function questionnairePolicyFixture(string $slug): array
{
    $org = app(BootstrapOrganization::class)->handle(User::factory()->create(), $slug, $slug, 'XOF');
    $owner = Membership::query()->where('organization_id', $org->id)->sole();
    $cycle = app(CreateQuestionnaireCycle::class)->handle($org, $owner, ['name' => 'Cycle', 'starts' => '2026-01-01', 'ends' => '2026-12-31']);
    $draft = app(SaveReviewTemplateDraft::class)->handle($org, $owner, null, 0, [
        'schema_version' => 1, 'name' => ['en' => 'Synthetic template'],
        'reviewers' => [['role' => 'self', 'performance' => '100', 'development' => '0']],
        'sections' => [['key' => 'work', 'axis' => 'performance', 'label' => ['en' => 'Work'], 'weight' => '100', 'questions' => [[
            'key' => 'rating', 'type' => 'rating', 'label' => ['en' => 'Rating'], 'pillar' => 'purpose', 'required' => true,
            'weight' => '100', 'na_policy' => 'not_allowed', 'scoring' => 'numeric',
            'numeric_rule' => ['minimum' => '0', 'maximum' => '10', 'direction' => 'higher'],
        ]]]],
    ]);

    return [$org, $owner, $cycle, app(PublishReviewTemplate::class)->handle($org, $owner, $draft->id, 1)];
}

it('publishes exact immutable cycle-template versions and rejects stale revisions', function (): void {
    [$org, $owner, $cycle, $version] = questionnairePolicyFixture('scoring-policy');
    $action = app(PublishQuestionnaireScoringPolicy::class);
    $bands = [['key' => 'growing', 'minimum' => '0'], ['key' => 'established', 'minimum' => '69.999999']];
    $first = $action->handle($org, $owner, $cycle->id, $version->id, null, $bands, ['performance' => ['middle' => '19.123456', 'high' => '79.999999']], 'Approved policy');
    $bands[1]['minimum'] = '72';
    $second = $action->handle($org, $owner, $cycle->id, $version->id, $first->id, $bands, [], 'Corrected threshold');
    expect($first->fresh()->definition['gradeBands'][1]['minimum'])->toBe('69.999999')
        ->and($first->fresh()->definition['axisThresholds']['performance']['middle'])->toBe('19.123456')
        ->and($second->definition['gradeBands'][1]['minimum'])->toBe('72.000000')
        ->and($second->definition['axisThresholds'])->toBe([])
        ->and($second->version)->toBe(2)
        ->and($second->predecessor_id)->toBe($first->id);
    expect(fn () => $action->handle($org, $owner, $cycle->id, $version->id, $first->id, $bands, [], 'Stale'))->toThrow(ValidationException::class)
        ->and(fn () => $first->update(['reason' => 'Overwrite']))->toThrow(LogicException::class)
        ->and(fn () => $first->delete())->toThrow(LogicException::class);
    $this->assertDatabaseCount('questionnaire_scoring_policies', 2);
});

it('rejects foreign cycles or versions, non-managers and ambiguous grade ranges', function (): void {
    [$org, $owner, $cycle, $version] = questionnairePolicyFixture('scoring-policy-home');
    [, $foreignOwner, $foreignCycle, $foreignVersion] = questionnairePolicyFixture('scoring-policy-foreign');
    $actor = Membership::create(['organization_id' => $org->id, 'user_id' => User::factory()->create()->id, 'status' => 'active']);
    $action = app(PublishQuestionnaireScoringPolicy::class);
    $bands = [['key' => 'baseline', 'minimum' => '0'], ['key' => 'high', 'minimum' => '80']];
    expect(fn () => $action->handle($org, $actor, $cycle->id, $version->id, null, $bands, [], 'Denied'))->toThrow(AuthorizationException::class)
        ->and(fn () => $action->handle($org, $foreignOwner, $cycle->id, $version->id, null, $bands, [], 'Denied'))->toThrow(AuthorizationException::class)
        ->and(fn () => $action->handle($org, $owner, $foreignCycle->id, $version->id, null, $bands, [], 'Foreign'))->toThrow(ModelNotFoundException::class)
        ->and(fn () => $action->handle($org, $owner, $cycle->id, $foreignVersion->id, null, $bands, [], 'Foreign'))->toThrow(ModelNotFoundException::class);
    foreach ([
        [['key' => 'baseline', 'minimum' => '0.000001'], $bands[1]],
        [$bands[0], ['key' => 'high', 'minimum' => '0.000000']],
        [$bands[0], ['key' => 'baseline', 'minimum' => '81']],
        [$bands[0], ['key' => 'high', 'minimum' => '99.9999999']],
    ] as $invalid) {
        expect(fn () => $action->handle($org, $owner, $cycle->id, $version->id, null, $invalid, [], 'Invalid'))->toThrow(ValidationException::class);
    }
    expect(fn () => $action->handle($org, $owner, $cycle->id, $version->id, null, $bands, ['performance' => ['middle' => '65', 'high' => '20']], 'Invalid'))->toThrow(ValidationException::class)
        ->and(fn () => $action->handle($org, $owner, $cycle->id, $version->id, null, $bands, ['development' => ['middle' => '20', 'high' => '65']], 'Unscored axis'))->toThrow(ValidationException::class);
    $this->assertDatabaseCount('questionnaire_scoring_policies', 0);
});

it('keeps development only definitions independent of performance grade bands', function (): void {
    [$org, $owner, $cycle, $performance] = questionnairePolicyFixture('development-policy');
    $definition = $performance->definition;
    $definition['name'] = ['en' => 'Development only'];
    $definition['reviewers'] = [['role' => 'self', 'performance' => '0', 'development' => '100']];
    $definition['sections'][0]['axis'] = 'development';
    $draft = app(SaveReviewTemplateDraft::class)->handle($org, $owner, null, 0, $definition);
    $version = app(PublishReviewTemplate::class)->handle($org, $owner, $draft->id, 1);
    $action = app(PublishQuestionnaireScoringPolicy::class);
    $thresholds = ['development' => ['middle' => '40', 'high' => '80']];
    $policy = $action->handle($org, $owner, $cycle->id, $version->id, null, [], $thresholds, 'Development review');
    expect($policy->definition['gradeBands'])->toBe([])
        ->and($policy->definition['axisThresholds']['development']['high'])->toBe('80.000000')
        ->and(fn () => $action->handle($org, $owner, $cycle->id, $version->id, $policy->id, [['key' => 'low', 'minimum' => '0'], ['key' => 'high', 'minimum' => '80']], $thresholds, 'Invalid performance bands'))->toThrow(ValidationException::class);
});
