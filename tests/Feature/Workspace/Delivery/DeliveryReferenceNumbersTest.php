<?php

use App\Contracts\Numbering\ReferenceNumbers;
use App\Models\Membership;
use App\Models\User;
use App\Support\Numbering\NumberingSchemes;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Delivery\Actions\CreateProject;
use Modules\Delivery\Models\Project;
use Modules\Media\Models\MediaLibrary;
use Modules\Sales\Actions\CreateAccount;
use Modules\Support\Actions\CreateTicket;
use Modules\Support\Models\Ticket;

it('allocates board references from the stored client code and rolls allocation back on failure', function () {
    $owner = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($owner, 'Reference test', 'reference-test', 'XOF');
    $actor = Membership::query()->where('organization_id', $org->id)->firstOrFail();
    $account = app(CreateAccount::class)->handle($org, $actor, [
        'name' => 'Lome Office', 'kind' => 'client', 'status' => 'active', 'website' => null, 'country' => 'TG', 'owner_id' => $actor->id,
    ]);
    $account->update(['short_code' => 'LOM']);
    $this->actingAs($owner)->post("/work/{$org->slug}/delivery/desk/projects", [
        'name' => 'Automatic board project', 'account_id' => $account->id, 'manager_id' => $actor->id, 'stage' => 'Discover',
    ])->assertSessionHasNoErrors()->assertRedirect();
    expect(Project::query()->where('organization_id', $org->id)->sole()->code)->toBe('LOM-01');

    $input = ['account_id' => $account->id, 'contract_id' => null, 'name' => 'Rolled back', 'manager_id' => $actor->id, 'status' => 'active', 'starts' => '2026-03-01', 'ends' => null, 'currency' => 'XOF'];
    expect(fn () => DB::transaction(function () use ($org, $actor, $input) {
        app(CreateProject::class)->handle($org, $actor, $input);
        throw new RuntimeException('Rollback QA');
    }))->toThrow(RuntimeException::class);
    $second = app(CreateProject::class)->handle($org, $actor, array_replace($input, ['name' => 'Second']));
    expect($second->code)->toBe('LOM-02');
    $manual = app(CreateProject::class)->handle($org, $actor, $input + ['code' => 'old-99']);
    expect($manual->code)->toBe('OLD-99');
    expect(Project::query()->where('organization_id', $org->id)->count())->toBe(3);

    $payload = ['project_id' => $second->id, 'expected_account_id' => $account->id, 'access_id' => null, 'assigned_to' => null, 'subject' => 'Support QA', 'details' => 'Fixture', 'priority' => 3, 'respond_by' => null];
    $one = app(CreateTicket::class)->handle($org, $payload);
    $two = app(CreateTicket::class)->handle($org, $payload);
    expect($one->reference)->toBe('SUP-00001');
    expect($two->reference)->toBe('SUP-00002');
    expect(Ticket::query()->where('organization_id', $org->id)->count())->toBe(2);
    $legacy = Ticket::create(['organization_id' => $org->id, 'project_id' => $second->id, 'subject' => 'Existing request', 'details' => 'Original', 'priority' => 3, 'status' => 'open']);
    expect($legacy->reference)->toBeNull();
    $this->artisan('numbering:sync-counters')->assertSuccessful();
    expect($legacy->fresh()->reference)->toBeNull();
    $this->artisan('numbering:sync-counters', ['--organization' => $org->id])->assertSuccessful();
    expect($legacy->fresh()->reference)->toBeNull();
    $this->artisan('numbering:sync-counters', ['--type' => 'support_ticket'])->assertSuccessful();
    expect($legacy->fresh()->reference)->toBeNull();
    $this->artisan('numbering:sync-counters', ['--organization' => 'invalid', '--type' => 'support_ticket'])->assertFailed();
    $this->artisan('numbering:sync-counters', ['--organization' => $org->id + 10000, '--type' => 'support_ticket'])->assertFailed();
    expect($legacy->fresh()->reference)->toBeNull();
    $this->artisan('numbering:sync-counters', ['--organization' => $org->id, '--type' => 'support_ticket', '--dry-run' => true])->assertSuccessful();
    expect($legacy->fresh()->reference)->toBeNull();
    $this->artisan('numbering:sync-counters', ['--organization' => $org->id, '--type' => 'support_ticket'])->assertSuccessful();
    expect($legacy->fresh()->reference)->toBe('SUP-00003');
    $this->artisan('numbering:sync-counters', ['--organization' => $org->id, '--type' => 'support_ticket'])->assertSuccessful();
    expect($legacy->fresh()->reference)->toBe('SUP-00003');
    expect($one->fresh()->reference)->toBe('SUP-00001');
    $schemeId = DB::table('numbering_schemes')->where('organization_id', $org->id)->where('document_type', 'support_ticket')->value('id');
    DB::table('numbering_counters')->where('scheme_id', $schemeId)->update(['last_value' => 9]);
    $this->artisan('numbering:sync-counters', ['--organization' => $org->id, '--type' => 'support_ticket'])->assertSuccessful();
    expect((int) DB::table('numbering_counters')->where('scheme_id', $schemeId)->value('last_value'))->toBe(9);
    $this->actingAs($owner)->get("/work/{$org->slug}/support")->assertOk()->assertInertia(fn ($page) => $page->has('tickets', 3)->where('tickets', fn ($rows) => collect($rows)->pluck('reference')->sort()->values()->all() === ['SUP-00001', 'SUP-00002', 'SUP-00003']));
});

it('rejects a colliding project media key and uses a common counter for unscoped patterns', function () {
    $owner = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($owner, 'Reference collision', 'reference-collision', 'XOF');
    $actor = Membership::query()->where('organization_id', $org->id)->firstOrFail();
    $account = app(CreateAccount::class)->handle($org, $actor, [
        'name' => 'Account one', 'kind' => 'client', 'status' => 'active', 'website' => null, 'country' => 'TG', 'owner_id' => $actor->id,
    ]);
    $other = app(CreateAccount::class)->handle($org, $actor, [
        'name' => 'Account two', 'kind' => 'client', 'status' => 'active', 'website' => null, 'country' => 'TG', 'owner_id' => $actor->id,
    ]);
    $input = ['account_id' => $account->id, 'contract_id' => null, 'name' => 'Manual project', 'manager_id' => $actor->id, 'status' => 'active', 'starts' => '2026-03-01', 'ends' => null, 'currency' => 'XOF'];
    $manual = app(CreateProject::class)->handle($org, $actor, $input + ['code' => 'ABC-01']);
    $space = MediaLibrary::query()->where('organization_id', $org->id)->where('code', 'project-abc-01')->sole();
    app(NumberingSchemes::class)->save($org->id, 'project', null, 'ABC_{SEQ:2}', 'never', 1);
    expect(fn () => app(CreateProject::class)->handle($org, $actor, $input))->toThrow(ValidationException::class);
    expect(Project::query()->where('organization_id', $org->id)->count())->toBe(1);
    expect($space->fresh()->scope_id)->toBe($manual->id);
    app(NumberingSchemes::class)->save($org->id, 'project', null, 'PRO-{SEQ:2}', 'never', 1);
    $first = app(CreateProject::class)->handle($org, $actor, $input);
    $second = app(CreateProject::class)->handle($org, $actor, array_replace($input, ['account_id' => $other->id]));
    expect($first->code)->toBe('PRO-01');
    expect($second->code)->toBe('PRO-02');
    $scheme = collect(app(ReferenceNumbers::class)->schemes($org->id))->firstWhere('documentType', 'project');
    expect($scheme->nextNumber)->toBe('PRO-03');
});

it('uses client reference allocation on the legacy project creation route regardless of submitted code', function () {
    $owner = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($owner, 'Legacy project route', 'legacy-project-route', 'XOF');
    $actor = Membership::query()->where('organization_id', $org->id)->firstOrFail();
    $account = app(CreateAccount::class)->handle($org, $actor, [
        'name' => 'Lome client', 'kind' => 'client', 'status' => 'active', 'website' => null, 'country' => 'TG', 'owner_id' => $actor->id,
    ]);
    $account->update(['short_code' => 'LOM']);
    $input = ['account_id' => $account->id, 'contract_id' => null, 'name' => 'Legacy form', 'manager_id' => $actor->id, 'status' => 'active', 'starts' => '2026-03-01', 'ends' => null, 'currency' => 'XOF'];
    $this->actingAs($owner)->post("/work/{$org->slug}/delivery/projects", $input + ['code' => 'FORGED-99'])
        ->assertSessionHasNoErrors()->assertRedirect();
    expect(Project::query()->where('organization_id', $org->id)->sole()->code)->toBe('LOM-01');
    $this->post("/work/{$org->slug}/delivery/projects", array_replace($input, ['name' => 'No submitted code']))
        ->assertSessionHasNoErrors()->assertRedirect();
    expect(Project::query()->where('organization_id', $org->id)->where('name', 'No submitted code')->sole()->code)->toBe('LOM-02');
    $manual = app(CreateProject::class)->handle($org, $actor, array_replace($input, ['name' => 'Historical import', 'code' => 'old-99']));
    expect($manual->code)->toBe('OLD-99');
    expect(Project::query()->where('organization_id', $org->id)->count())->toBe(3);
});
