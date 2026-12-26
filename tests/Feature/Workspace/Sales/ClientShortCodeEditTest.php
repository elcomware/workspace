<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Contracts\Numbering\ReferenceNumbers;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Sales\Models\Account;

it('lets a sales manager repair an missing unused client code without rewriting the client number', function () {
    $owner = User::factory()->create();
    $dir = app(OrganizationProvisioning::class);
    $org = $dir->bootstrap($owner, 'Numbering QA', 'numbering-qa');
    $account = Account::create(['organization_id' => $org->id, 'name' => 'Synthetic unassigned client code', 'kind' => 'client', 'status' => 'active']);
    $number = $account->client_number;
    DB::table('accounts')->where('id', $account->id)->update(['short_code' => null]);
    $base = '/work/numbering-qa/sales';
    $this->actingAs($owner)->getJson($base.'/account-short-codes?search=unassigned')->assertOk()->assertJsonPath('accounts.0.id', $account->id)->assertJsonPath('accounts.0.locked', false);
    $this->patchJson($base.'/accounts/'.$account->id.'/short-code', ['short_code' => ' abc '])->assertOk()->assertJsonPath('short_code', 'ABC');
    expect($account->refresh()->client_number)->toBe($number)->and($account->short_code)->toBe('ABC');
    $this->patchJson($base.'/accounts/'.$account->id.'/short-code', ['short_code' => 'AB1'])->assertUnprocessable();
    $other = Account::create(['organization_id' => $org->id, 'name' => 'Synthetic other', 'kind' => 'client', 'status' => 'active']);
    $this->patchJson($base.'/accounts/'.$other->id.'/short-code', ['short_code' => 'ABC'])->assertUnprocessable();
    $member = User::factory()->create();
    $dir->addMember($org, $member, 'Ordinary', 'member', $org->memberships()->sole());
    $this->actingAs($member)->getJson($base.'/account-short-codes')->assertForbidden();
    $this->patchJson($base.'/accounts/'.$account->id.'/short-code', ['short_code' => 'XYZ'])->assertForbidden();
});

it('freezes the short code after any first project without changing reference history', function () {
    $owner = User::factory()->create();
    $org = app(OrganizationProvisioning::class)->bootstrap($owner, 'Numbering Project', 'numbering-project');
    $actor = Membership::query()->where('organization_id', $org->id)->sole();
    $account = Account::create(['organization_id' => $org->id, 'name' => 'Synthetic client', 'kind' => 'client', 'status' => 'active']);
    $base = '/work/numbering-project';
    $this->actingAs($owner)->post($base.'/delivery/desk/projects', ['name' => 'First synthetic project', 'account_id' => $account->id, 'manager_id' => $actor->id, 'stage' => 'Develop'])->assertRedirect()->assertSessionHasNoErrors();
    $snapshot = DB::table('projects')->where('account_id', $account->id)->get(['id', 'code'])->all();
    $counters = DB::table('numbering_counters')->where('organization_id', $org->id)->orderBy('id')->get()->all();
    $this->patchJson($base.'/sales/accounts/'.$account->id.'/short-code', ['short_code' => 'NEW'])->assertConflict();
    $this->patchJson($base.'/sales/accounts/'.$account->id.'/short-code', ['short_code' => $account->short_code])->assertOk()->assertJsonPath('locked', true);
    expect(DB::table('projects')->where('account_id', $account->id)->get(['id', 'code'])->all())->toEqual($snapshot)->and(DB::table('numbering_counters')->where('organization_id', $org->id)->orderBy('id')->get()->all())->toEqual($counters);
});

it('does not reassign a historically used scoped counter and keeps accounts tenant-local', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $dir = app(OrganizationProvisioning::class);
    $org = $dir->bootstrap($owner, 'Scope QA', 'scope-qa');
    $foreign = $dir->bootstrap($other, 'Foreign scope QA', 'foreign-scope-qa');
    $account = Account::create(['organization_id' => $org->id, 'name' => 'First synthetic', 'kind' => 'client', 'status' => 'active', 'short_code' => 'OLD']);
    $unused = Account::create(['organization_id' => $org->id, 'name' => 'Second synthetic', 'kind' => 'client', 'status' => 'active', 'short_code' => 'UNUS']);
    $elsewhere = Account::create(['organization_id' => $foreign->id, 'name' => 'Foreign synthetic', 'kind' => 'client', 'status' => 'active', 'short_code' => 'OLD']);
    DB::transaction(fn () => app(ReferenceNumbers::class)->next($org->id, 'project', now()->toDateString(), null, 'OLD'));
    $base = '/work/scope-qa/sales';
    $this->actingAs($owner)->patchJson($base.'/accounts/'.$account->id.'/short-code', ['short_code' => 'NEW'])->assertConflict();
    $this->patchJson($base.'/accounts/'.$unused->id.'/short-code', ['short_code' => 'OLD'])->assertUnprocessable();
    $this->patchJson($base.'/accounts/'.$elsewhere->id.'/short-code', ['short_code' => 'NEW'])->assertNotFound();
    $this->actingAs($other)->patchJson('/work/foreign-scope-qa/sales/accounts/'.$elsewhere->id.'/short-code', ['short_code' => 'NEW'])->assertOk();
    expect($account->refresh()->short_code)->toBe('OLD')->and($elsewhere->refresh()->short_code)->toBe('NEW');
});
