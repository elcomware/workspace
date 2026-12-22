<?php

use App\Models\Membership;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Performance\Models\ReviewTemplate;
use Modules\Performance\Models\ReviewTemplateVersion;
use Modules\Performance\Services\ReviewTemplateWorkspace;

it('opens a manager-only catalogue, saves and publishes a template, and scopes version reads', function () {
    $owner = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($owner, 'Templates workspace', 'templates-workspace', 'XOF');
    $foreignUser = User::factory()->create();
    $foreign = app(BootstrapOrganization::class)->handle($foreignUser, 'Other templates', 'other-templates-workspace', 'XOF');
    $ordinary = User::factory()->create();
    Membership::create(['organization_id' => $org->id, 'user_id' => $ordinary->id, 'status' => 'active']);
    $base = "/work/{$org->slug}/performance/templates";
    $this->actingAs($owner)->get($base)->assertOk()->assertInertia(fn (Assert $page) => $page->component('performance/templates')->has('templates', 0)->where('selected', null));
    $definition = [
        'schema_version' => 1,
        'name' => ['en' => 'Qualitative feedback', 'fr' => 'Retour qualitatif'],
        'reviewers' => [['role' => 'manager', 'performance' => '0', 'development' => '0']],
        'sections' => [['key' => 'feedback', 'axis' => 'performance', 'label' => ['en' => 'Feedback'], 'weight' => '0', 'questions' => [
            ['key' => 'narrative', 'type' => 'rich_text', 'label' => ['en' => 'Evidence'], 'required' => false, 'weight' => '0', 'na_policy' => 'exclude', 'scoring' => 'qualitative'],
        ]]],
    ];
    $this->post($base, ['revision' => 0, 'definition' => $definition])->assertRedirect();
    $template = ReviewTemplate::query()->where('organization_id', $org->id)->sole();
    $this->get($base.'?template='.$template->id)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('templates', 1)->where('templates.0.name.en', 'Qualitative feedback')->where('templates.0.hasDraft', true)
        ->missing('templates.0.definition')->where('selected.id', $template->id)->where('selected.revision', 1)->where('selected.definition.name.fr', 'Retour qualitatif'));
    $this->post($base.'/'.$template->id.'/publish', ['revision' => 1])->assertRedirect();
    $version = ReviewTemplateVersion::query()->where('organization_id', $org->id)->sole();
    $this->get($base.'?template='.$template->id.'&version='.$version->id)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('templates.0.hasDraft', false)->where('templates.0.version', 1)->where('selected.readOnly', true)->where('selected.version', 1));
    $richText = ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Evidence', 'marks' => [['type' => 'underline']]]]]]];
    $this->postJson($base.'/preview-answer', ['content' => $richText])->assertOk()->assertJsonPath('content', $richText)->assertHeader('Cache-Control', 'no-store, private');
    $this->postJson($base.'/preview-answer', ['content' => ['type' => 'html']])->assertUnprocessable();
    $this->actingAs($ordinary)->postJson($base.'/preview-answer', ['content' => $richText])->assertForbidden();
    $this->actingAs($ordinary)->get($base)->assertForbidden();
    $this->actingAs($foreignUser)->get($base)->assertNotFound();
    $this->actingAs($foreignUser)->get("/work/{$foreign->slug}/performance/templates?template={$template->id}")->assertNotFound();
});

it('lists only template metadata in one query at 25 and 500 drafts', function () {
    $org = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Scale templates', 'scale-templates', 'XOF');
    $actor = Membership::query()->where('organization_id', $org->id)->firstOrFail();
    $add = function (int $from, int $to) use ($org, $actor): void {
        foreach (array_chunk(range($from, $to), 50) as $chunk) {
            DB::table('review_templates')->insert(array_map(fn ($n) => [
                'organization_id' => $org->id,
                'created_by' => $actor->id,
                'draft_revision' => 1,
                'draft_definition' => json_encode([
                    'schema_version' => 1, 'name' => ['en' => 'Template '.$n],
                    'reviewers' => [['role' => 'manager', 'performance' => '0', 'development' => '0']],
                    'sections' => [],
                ], JSON_THROW_ON_ERROR),
            ], $chunk));
        }
    };
    $workspace = app(ReviewTemplateWorkspace::class);
    $measure = function (int $count) use ($org, $workspace): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $list = $workspace->forOrganization($org->id, null, null);
            expect($list['templates'])->toHaveCount($count)
                ->and($list['selected'])->toBeNull()
                ->and($list['templates'][0])->not->toHaveKey('definition');

            return count(DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    };
    $add(1, 25);
    $small = $measure(25);
    $add(26, 500);
    expect($measure(500))->toBe($small)->and($small)->toBe(1);
});
