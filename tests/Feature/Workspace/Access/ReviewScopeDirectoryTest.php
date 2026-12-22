<?php

use App\Contracts\Access\ReviewScopeDirectory;
use App\Models\Membership;
use App\Models\User;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Models\Team;
use Modules\Access\Models\TeamMember;
use Modules\Access\Models\Unit;

it('returns tenant-scoped dated team membership, current active accounts and only current lead facts', function () {
    $this->travelTo(now()->setDate(2026, 12, 22));
    $org = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Scope', 'scope', 'XOF');
    $other = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Other Scope', 'other-scope', 'XOF');
    $lead = Membership::query()->where('organization_id', $org->id)->firstOrFail();
    $member = fn ($status) => Membership::create(['organization_id' => $org->id, 'user_id' => User::factory()->create()->id, 'status' => $status]);
    $active = $member('active');
    $suspended = $member('suspended');
    $expired = $member('active');
    $future = $member('active');
    $root = Unit::create(['organization_id' => $org->id, 'name' => 'Operations', 'code' => 'OPS', 'lead_id' => $lead->id]);
    $unit = Unit::create(['organization_id' => $org->id, 'name' => 'Delivery', 'code' => 'DEL', 'parent_id' => $root->id, 'lead_id' => $suspended->id]);
    $team = Team::create(['organization_id' => $org->id, 'unit_id' => $unit->id, 'name' => 'Team A', 'lead_id' => $lead->id]);
    $empty = Team::create(['organization_id' => $org->id, 'unit_id' => $unit->id, 'name' => 'Empty']);
    $foreignUnit = Unit::create(['organization_id' => $other->id, 'name' => 'Operations', 'code' => 'OPS']);
    Team::create(['organization_id' => $other->id, 'unit_id' => $foreignUnit->id, 'name' => 'Team A']);
    $assign = fn ($m, $starts, $ends = null) => TeamMember::create(['organization_id' => $org->id, 'team_id' => $team->id, 'member_id' => $m->id, 'starts' => $starts, 'ends' => $ends]);
    $assign($lead, '2026-01-01');
    $assign($active, '2026-01-01', '2026-12-22');
    $assign($active, '2026-02-01');
    $assign($suspended, '2026-01-01');
    $assign($expired, '2026-01-01', '2026-10-01');
    $assign($future, '2027-01-01');
    $directory = app(ReviewScopeDirectory::class);
    $today = $directory->onDate($org->id, '2026-12-22');
    expect($today->units)->toHaveCount(2)
        ->and($today->units[$unit->id]->parentId)->toBe($root->id)
        ->and($today->units[$root->id]->leadMembershipId)->toBe($lead->id)
        ->and($today->units[$unit->id]->leadMembershipId)->toBeNull()
        ->and($today->teams)->toHaveCount(2)
        ->and($today->teams[$team->id]->unitId)->toBe($unit->id)
        ->and($today->teams[$team->id]->leadMembershipId)->toBe($lead->id)
        ->and($today->teams[$team->id]->membershipIds)->toBe([$lead->id, $active->id, $suspended->id])
        ->and($today->teams[$empty->id]->membershipIds)->toBe([])
        ->and($today->activeMembershipIds)->toContain($active->id, $lead->id)
        ->and($today->activeMembershipIds)->not->toContain($suspended->id);
    $past = $directory->onDate($org->id, '2026-09-30');
    expect($past->teams[$team->id]->membershipIds)->toBe([$lead->id, $active->id, $suspended->id, $expired->id])
        ->and($past->teams[$team->id]->leadMembershipId)->toBeNull()
        ->and($past->units[$root->id]->leadMembershipId)->toBeNull();
    $this->travelBack();
});
