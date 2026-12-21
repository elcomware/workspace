<?php

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\OrganizationProvisioning;
use App\Contracts\Documents\LetterDrafts;
use App\Contracts\Publishing\ContentItem;
use App\Contracts\Publishing\SiteContent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Marketing\Http\Controllers\MarketingController;
use Modules\Marketing\Models\Campaign;
use Tests\TestCase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\post;

uses(TestCase::class, RefreshDatabase::class);

it('plans only journal articles, promotes published work and drafts branded copy', function () {
    $user = User::factory()->create();
    app(OrganizationProvisioning::class)->bootstrap($user, 'Marketing Studio', 'marketing-studio');
    actingAs($user);
    $access = Mockery::mock(AccessControl::class);
    $access->shouldReceive('hasPermission')->withArgs(static fn ($actor, $organization, $code): bool => $actor->id === $user->id && $code === 'marketing.manage')->andReturnTrue();
    app()->when(MarketingController::class)->needs(AccessControl::class)->give(static fn () => $access);
    $content = Mockery::mock(SiteContent::class);
    $content->shouldReceive('contentItems')->andReturn([
        new ContentItem(
            1,
            'article',
            'Guide',
            true,
            now()->toIso8601String(),
            '/journal/guide',
            ['en' => 'Field Guide', 'fr' => 'Guide terrain'],
            ['en' => 'A concise summary for teams.', 'fr' => 'Un résumé concis.'],
            ['en' => 'Full practical body copy.', 'fr' => 'Contenu pratique complet.'],
        ),
        new ContentItem(2, 'article', 'Draft', false, now()->toIso8601String(), null),
        new ContentItem(3, 'landing', 'Home', true, now()->toIso8601String(), '/'),
    ]);
    app()->instance(SiteContent::class, $content);
    $drafts = Mockery::mock(LetterDrafts::class);
    $drafts->shouldReceive('draft')
        ->once()
        ->withArgs(static function ($organization, $actor, string $kind, string $title, string $body): bool {
            return $kind === 'Email'
                && $title === 'Journal guide'
                && str_contains($body, 'Field Guide')
                && str_contains($body, 'A concise summary for teams.')
                && str_contains($body, 'Full practical body copy.')
                && str_contains($body, '/site/marketing-studio/en/journal/guide');
        })
        ->andReturn(42);
    app()->instance(LetterDrafts::class, $drafts);
    $url = '/work/marketing-studio/marketing/campaigns';
    $plan = ['name' => 'Journal guide', 'due' => '2027-01-05', 'channel' => 'Email'];
    post($url, $plan + ['article_id' => 3])->assertRedirect()->assertSessionHasErrors('article_id');
    post($url, $plan + ['article_id' => 2])->assertRedirect()->assertSessionHasNoErrors();
    $campaign = Campaign::query()->sole();
    $edit = $url.'/'.$campaign->id;
    post($edit.'/status', ['status' => 'ready'])->assertRedirect()->assertSessionHasErrors('status');
    post($edit.'/draft')->assertRedirect()->assertSessionHasErrors('campaign');
    post($edit, $plan + ['article_id' => 1])->assertRedirect()->assertSessionHasNoErrors();
    post($url.'/ready', ['ids' => [$campaign->id]])->assertRedirect()->assertSessionHasNoErrors();
    expect($campaign->refresh()->status)->toBe('ready');
    post($edit.'/draft')->assertRedirect('/work/marketing-studio/documents');
    post($edit.'/status', ['status' => 'complete'])->assertRedirect()->assertSessionHasNoErrors();
    post($edit, $plan + ['article_id' => 1])->assertRedirect()->assertSessionHasErrors('campaign');
    post($edit.'/status', ['status' => 'planned'])->assertRedirect()->assertSessionHasNoErrors();
    expect($campaign->refresh()->status)->toBe('planned');
});
