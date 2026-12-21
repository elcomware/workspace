<?php

use App\Models\Membership;
use App\Models\Organization;
use App\Models\PersonalNote;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Schema;

it('installs all 12 starter tables and 2 media tables', function () {
    $expected = [
        'users',
        'sessions',
        'password_reset_tokens',
        'passkeys',
        'organizations',
        'memberships',
        'personal_notes',
        'cache',
        'cache_locks',
        'jobs',
        'job_batches',
        'failed_jobs',
        'media_libraries',
        'media_folders',
    ];

    foreach ($expected as $table) {
        expect(Schema::hasTable($table))->toBeTrue("Expected table [{$table}] to exist.");
    }
});

it('enforces organization defaults, unique slugs, and restricted deletion', function () {
    $org = Organization::create([
        'name' => 'Elcomware Studio',
        'slug' => 'elcomware-studio',
    ]);

    expect($org->fresh()?->currency)->toBe('XOF');

    expect(fn () => Organization::create([
        'name' => 'Duplicate Slug',
        'slug' => 'elcomware-studio',
    ]))->toThrow(QueryException::class);

    $user = User::factory()->create();
    $membership = Membership::create([
        'organization_id' => $org->id,
        'user_id' => $user->id,
    ]);

    expect($membership->fresh()?->status)->toBe('invited');
    expect(fn () => $org->delete())->toThrow(QueryException::class);
});

it('enforces unique memberships, restricted user deletion, and Eloquent relationships', function () {
    $org = Organization::create([
        'name' => 'Workspace Alpha',
        'slug' => 'workspace-alpha',
    ]);
    $user = User::factory()->create();

    $membership = Membership::create([
        'organization_id' => $org->id,
        'user_id' => $user->id,
        'status' => 'active',
    ]);

    expect(fn () => Membership::create([
        'organization_id' => $org->id,
        'user_id' => $user->id,
    ]))->toThrow(QueryException::class);

    expect($membership->organization->is($org))->toBeTrue()
        ->and($membership->user->is($user))->toBeTrue()
        ->and($org->memberships)->toHaveCount(1)
        ->and($org->users->pluck('id')->all())->toBe([$user->id])
        ->and($user->memberships)->toHaveCount(1)
        ->and($user->organizations->pluck('id')->all())->toBe([$org->id]);

    expect(fn () => $user->delete())->toThrow(QueryException::class);
});

it('casts personal note content as an array and cascades deletion with the user', function () {
    $user = User::factory()->create();
    $content = [
        'type' => 'doc',
        'content' => [
            ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Phase one note']]],
        ],
    ];

    $note = PersonalNote::create([
        'user_id' => $user->id,
        'content' => $content,
    ]);

    expect($note->fresh()?->content)->toBe($content)
        ->and($note->user->is($user))->toBeTrue()
        ->and($user->personalNotes->pluck('id')->all())->toBe([$note->id]);

    $user->delete();

    $this->assertDatabaseMissing('personal_notes', ['id' => $note->id]);
});
