<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\LazyLoadingViolationException;

it('rejects accidental lazy loading outside production', function () {
    expect(Model::preventsLazyLoading())->toBeTrue();

    $owner = User::factory()->create();
    $org = app(OrganizationProvisioning::class)->bootstrap($owner, 'Lazy loading QA', 'lazy-loading-qa');
    Membership::create(['organization_id' => $org->id, 'user_id' => User::factory()->create()->id, 'status' => 'active']);

    $members = Membership::query()->where('organization_id', $org->id)->get();
    expect($members)->toHaveCount(2);
    expect(fn () => $members->firstOrFail()->user)->toThrow(LazyLoadingViolationException::class);
    expect(Membership::query()->with('user')->where('organization_id', $org->id)->get()->firstOrFail()->user)->toBeInstanceOf(User::class);
});
