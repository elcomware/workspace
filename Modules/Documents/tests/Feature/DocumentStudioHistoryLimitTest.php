<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Contracts\Documents\DocumentLibrary;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Modules\Documents\Models\Document;
use Modules\Documents\Models\DocumentVersion;
use Tests\TestCase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

uses(TestCase::class, RefreshDatabase::class);

it('loads exactly the newest six versions per visible draft and retains older versions for authorized consumers', function () {
    $user = User::factory()->create();
    $provision = app(OrganizationProvisioning::class);
    $org = $provision->bootstrap($user, 'History studio', 'history-studio');
    $other = $provision->bootstrap($user, 'Other history studio', 'other-history-studio');
    $actor = Membership::query()->where('organization_id', $org->id)->where('user_id', $user->id)->sole();
    $otherActor = Membership::query()->where('organization_id', $other->id)->where('user_id', $user->id)->sole();
    $make = static function (Membership $member, string $title, int $count): Document {
        $doc = Document::query()->create([
            'organization_id' => $member->organization_id, 'owner_id' => $member->id,
            'kind' => 'letter', 'title' => $title, 'status' => 'draft',
        ]);
        foreach (range(1, $count) as $version) {
            DocumentVersion::query()->create([
                'organization_id' => $member->organization_id, 'document_id' => $doc->id,
                'editor_id' => $member->id, 'revision' => $version,
                'content' => ['body' => $title.' revision '.$version],
            ]);
        }

        return $doc;
    };
    $older = $make($actor, 'Old synthetic draft', 30);
    $newer = $make($actor, 'Other synthetic draft', 8);
    $make($otherActor, 'Unrelated organization', 9);
    $restored = $older->versions()->where('revision', 1)->sole();

    $count = 0;
    DocumentVersion::retrieved(static function () use (&$count): void {
        $count++;
    });

    actingAs($user);
    DB::enableQueryLog();
    try {
        $response = get("/work/{$org->slug}/documents");
        $versionLoads = array_filter(DB::getQueryLog(), fn (array $entry): bool => str_contains($entry['query'], 'document_versions')
            && ! str_contains($entry['query'], 'count(*)'));
    } finally {
        DB::disableQueryLog();
        DB::flushQueryLog();
    }
    $response->assertOk()->assertInertia(function (AssertableInertia $page) use ($older, $newer): void {
        $page->component('documents/index')->has('records', 2)
            ->where('records.0.id', (string) $newer->id)->has('records.0.revisions', 6)
            ->where('records.1.id', (string) $older->id)->has('records.1.revisions', 6);
        foreach (range(0, 5) as $i) {
            $page->where("records.0.revisions.{$i}.number", 8 - $i)
                ->where("records.1.revisions.{$i}.number", 30 - $i)
                ->where("records.1.revisions.{$i}.draft.body", 'Old synthetic draft revision '.(30 - $i));
        }
        $page->where('stats.versions', 38);
    });

    expect($versionLoads)->toHaveCount(1);
    expect($count)->toBe(12);
    expect($older->versions()->count())->toBe(30);
    $library = app(DocumentLibrary::class);
    expect($library->versions($org->id, [$restored->id])[$restored->id]->revision)->toBe(1);
    expect($library->versions($other->id, [$restored->id]))->toBe([]);
});
