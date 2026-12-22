<?php

use App\Models\Membership;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Performance\Actions\PublishReviewTemplate;
use Modules\Performance\Actions\SaveReviewTemplateDraft;
use Modules\Performance\Models\ReviewTemplateVersion;

it('keeps every published definition immutable, rejects stale drafts and limits authorship to authorised members', function () {
    $owner = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($owner, 'Templates', 'templates', 'XOF');
    $actor = Membership::query()->where('organization_id', $org->id)->firstOrFail();
    $outside = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Foreign', 'foreign-templates', 'XOF');
    $outsider = Membership::query()->where('organization_id', $outside->id)->firstOrFail();
    $ordinary = Membership::create(['organization_id' => $org->id, 'user_id' => User::factory()->create()->id, 'status' => 'active']);
    $definition = [
        'schema_version' => 1,
        'name' => ['en' => 'Annual review'],
        'reviewers' => [['role' => 'manager', 'performance' => '100', 'development' => '0']],
        'sections' => [['key' => 'result', 'axis' => 'performance', 'label' => ['en' => 'Result'], 'weight' => '100', 'questions' => [
            ['key' => 'narrative', 'type' => 'rich_text', 'label' => ['en' => 'Evidence'], 'pillar' => 'purpose', 'required' => true, 'weight' => '100', 'na_policy' => 'not_allowed', 'scoring' => 'rubric',
                'rubric' => [['key' => 'needs', 'label' => ['en' => 'Needs support'], 'score' => '0'], ['key' => 'meets', 'label' => ['en' => 'Meets expectations'], 'score' => '100']]],
        ]]],
    ];
    // JSONB canonicalises object-key order, not the authored order of lists.
    $canonical = function (array $value) use (&$canonical): array {
        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $value[$key] = $canonical($item);
            }
        }
        if (! array_is_list($value)) {
            ksort($value);
        }

        return $value;
    };
    $save = app(SaveReviewTemplateDraft::class);
    $publish = app(PublishReviewTemplate::class);
    expect(fn () => $save->handle($org, $ordinary, null, 0, $definition))->toThrow(AuthorizationException::class);
    expect(fn () => $save->handle($org, $outsider, null, 0, $definition))->toThrow(AuthorizationException::class);
    $draft = $save->handle($org, $actor, null, 0, $definition);
    expect($draft->draft_revision)->toBe(1)->and($canonical($draft->draft_definition))->toBe($canonical($definition));
    expect(fn () => $save->handle($outside, $outsider, $draft->id, 1, $definition))->toThrow(ModelNotFoundException::class);
    expect(fn () => $publish->handle($outside, $outsider, $draft->id, 1))->toThrow(ModelNotFoundException::class);
    $first = $publish->handle($org, $actor, $draft->id, 1);
    expect($first->version)->toBe(1)->and($canonical($first->definition))->toBe($canonical($definition));
    expect($draft->fresh()->draft_definition)->toBeNull()->and($draft->fresh()->draft_revision)->toBe(2);
    expect(fn () => $publish->handle($org, $actor, $draft->id, 1))->toThrow(ValidationException::class);
    expect(fn () => $save->handle($org, $actor, $draft->id, 1, $definition))->toThrow(ValidationException::class);
    $secondDefinition = $definition;
    $secondDefinition['name']['en'] = 'Improved annual review';
    $second = $save->handle($org, $actor, $draft->id, 2, $secondDefinition);
    expect($second->draft_revision)->toBe(3);
    $published = $publish->handle($org, $actor, $draft->id, 3);
    expect($published->version)->toBe(2)->and($canonical($published->definition))->toBe($canonical($secondDefinition))
        ->and($canonical($first->fresh()->definition))->toBe($canonical($definition));
    expect(fn () => $first->update(['definition' => $secondDefinition]))->toThrow(LogicException::class);
    expect(fn () => $first->delete())->toThrow(LogicException::class);
    $unfinished = $secondDefinition;
    $unfinished['sections'][0]['questions'][0]['weight'] = '75';
    $incomplete = $save->handle($org, $actor, $draft->id, 4, $unfinished);
    expect($incomplete->draft_revision)->toBe(5);
    expect(fn () => $publish->handle($org, $actor, $draft->id, 5))->toThrow(ValidationException::class);
    expect(ReviewTemplateVersion::query()->where('organization_id', $org->id)->count())->toBe(2)
        ->and(DB::table('audit_events')->where('organization_id', $org->id)->where('action', 'performance.template_published')->count())->toBe(2);
});
