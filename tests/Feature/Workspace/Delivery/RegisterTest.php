<?php

use App\Models\Membership;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Delivery\Actions\CreateProject;
use Modules\Delivery\Actions\WriteRegister;
use Modules\Delivery\Services\RegisterData;
use Modules\Sales\Actions\CreateAccount;

it('versions tailored processes, protects internal evidence and requires client approval on shared changes', function () {
    $founder = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($founder, 'Delivery Studio', 'delivery-studio', 'XOF');
    $actor = Membership::query()->where('organization_id', $org->id)->firstOrFail();

    $account = app(CreateAccount::class)->handle($org, $actor, [
        'name' => 'Example Ministry',
        'kind' => 'public',
        'status' => 'active',
        'website' => null,
        'country' => 'TG',
        'owner_id' => $actor->id,
    ]);

    $project = app(CreateProject::class)->handle($org, $actor, [
        'account_id' => $account->id,
        'contract_id' => null,
        'code' => 'PRJ-MIN-01',
        'name' => 'Portal Rollout',
        'manager_id' => $actor->id,
        'status' => 'active',
        'starts' => '2026-01-01',
        'ends' => '2026-06-30',
        'currency' => 'XOF',
    ]);

    $write = app(WriteRegister::class);
    expect(RegisterData::processes())->toHaveCount(49);
    $input = ['kind' => 'Process', 'process' => '4.1', 'status' => 'Done', 'shared' => true, 'data' => ['evidence' => 'Restricted']];
    $write->handle($org, $project, $actor, $input);
    $r = DB::table('delivery_records')->first();
    expect((bool) $r->shared)->toBeFalse();
    $input += ['id' => $r->id, 'revision' => 1];
    $input['status'] = 'Verified';
    $write->handle($org, $project, $actor, $input);
    expect(fn () => $write->handle($org, $project, $actor, $input))->toThrow(ValidationException::class);
    expect(DB::table('delivery_record_history')->count())->toBe(2);
    $write->handle($org, $project, $actor, ['kind' => 'Change', 'title' => 'Review', 'status' => 'Open', 'shared' => true]);
    $change = DB::table('delivery_records')->where('kind', 'Change')->first();
    expect(fn () => $write->sponsorDecision($project->id, $change->change_id, $actor->id, true))->toThrow(ValidationException::class);
    $write->clientDecision($project->id, $change->id, 1, true, 'OK', 10);
    expect(DB::table('delivery_records')->where('kind', 'Change')->value('status'))->toBe('Client approved');
    foreach (['Sandbox onboarding', 'Deployment window'] as $title) {
        $write->handle($org, $project, $actor, ['kind' => 'Risk', 'title' => $title, 'status' => 'Open', 'data' => ['owner' => (string) $actor->id, 'probability' => '3', 'impact' => '4']]);
    }
    $query = http_build_query(['project' => $project->id, 'tab' => 'registers', 'kind' => 'Risk', 'cell' => '3-4', 'table' => json_encode(['search' => 'sandbox', 'perPage' => 1])]);
    $this->actingAs($founder)->get('/work/'.$org->slug.'/delivery?'.$query)->assertInertia(fn ($page) => $page->where('registers.server.total', 1)->where('registers.heat.3-4', 2)->has('registers.records', 1)->where('registers.records.0.title', 'Sandbox onboarding'));
});
