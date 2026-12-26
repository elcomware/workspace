<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\Documents\Models\Template;
use Tests\TestCase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

uses(TestCase::class, RefreshDatabase::class);

it('hydrates only current template candidates and preserves Studio ordering and names', function () {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $provisioning = app(OrganizationProvisioning::class);
    $org = $provisioning->bootstrap($owner, 'Studio Budget', 'studio-budget');
    $foreign = $provisioning->bootstrap($owner, 'Foreign Budget', 'foreign-budget');
    $actor = Membership::query()->where('organization_id', $org->id)->sole();
    $provisioning->addMember($org, $member, 'Studio reader', 'member', $actor);
    $entry = static fn (int $tenant, string $name, int $revision, string $date, array $body): array => [
        'organization_id' => $tenant, 'brand_id' => null, 'kind' => 'letter', 'name' => $name,
        'revision' => $revision, 'created_at' => $date, 'updated_at' => $date,
        'layout' => json_encode(['brand' => 'classic'], JSON_THROW_ON_ERROR),
        'body' => json_encode($body, JSON_THROW_ON_ERROR),
    ];

    $body = ['text' => str_repeat('obsolete synthetic body bytes ', 100)];
    foreach (['Alpha', 'alpha', 'Handbook'] as $name) {
        foreach (array_chunk(range(1, 100), 20) as $chunk) {
            DB::table('templates')->insert(array_map(
                static fn (int $revision): array => $entry($org->id, $name, $revision, '2026-12-31 12:00:00', $body),
                $chunk,
            ));
        }
    }
    $recent = '2026-12-17 09:00:00';
    $alpha = DB::table('templates')->insertGetId($entry($org->id, 'Alpha', 101, $recent, ['title' => 'Alpha current', 'text' => 'Current Alpha text']));
    $lowerAlpha = DB::table('templates')->insertGetId($entry($org->id, 'alpha', 101, $recent, ['title' => 'lowercase current']));
    $handbook = DB::table('templates')->insertGetId($entry($org->id, 'Handbook', 101, '2026-12-18 09:00:00', [
        'heading' => 'Current handbook heading', 'salutation' => 'Dear Studio reader,', 'closing' => 'Sincerely.',
    ]));
    $numeric = DB::table('templates')->insertGetId($entry($org->id, '010', 2, '2026-12-16 09:00:00', ['title' => 'Legacy numeric winner']));
    DB::table('templates')->insert($entry($org->id, '10', 1, '2026-12-25 09:00:00', ['title' => 'Legacy numeric loser']));
    DB::table('templates')->insert($entry($foreign->id, 'Handbook', 900, '2026-12-30 09:00:00', ['title' => 'Foreign handbook']));

    $reads = 0;
    $loaded = 0;
    $bytes = 0;
    DB::listen(static function (QueryExecuted $query) use (&$reads): void {
        if (str_contains($query->sql, 'from "templates"')) {
            $reads++;
        }
    });
    Event::listen('eloquent.retrieved: '.Template::class, static function (Template $template) use (&$loaded, &$bytes): void {
        $loaded++;
        $bytes += strlen((string) $template->getRawOriginal('body'));
    });

    actingAs($owner);
    get('/work/studio-budget/documents')->assertOk()->assertInertia(fn ($page) => $page
        ->component('documents/index')
        ->has('templates', 4)
        ->where('stats.templates', 4)
        ->where('templates.0.id', 't'.$handbook)
        ->where('templates.0.title', 'Current handbook heading')
        ->where('templates.0.body', 'Dear Studio reader,')
        ->where('templates.0.closing', 'Sincerely.')
        ->where('templates.1.id', 't'.$lowerAlpha)
        ->where('templates.1.name', 'alpha')
        ->where('templates.2.id', 't'.$alpha)
        ->where('templates.2.revision', 101)
        ->where('templates.3.id', 't'.$numeric)
        ->where('templates.3.name', '010'));
    fwrite(STDOUT, "Studio template lookup: {$reads} queries, {$loaded} hydrated models, {$bytes} body bytes.\n");
    expect($reads)->toBe(1)->and($loaded)->toBe(5)->and($bytes)->toBeLessThan(512);

    // Team templates remain readable; unrelated workspaces do not.
    actingAs($member);
    get('/work/studio-budget/documents')->assertOk()->assertInertia(fn ($page) => $page
        ->where('brandOperations.create', false)->where('brandOperations.update', false)->where('templateOperations.create', false)->where('templateOperations.update', false)->has('templates', 4)->where('templates.0.id', 't'.$handbook));
    get('/work/foreign-budget/documents')->assertNotFound();
});
