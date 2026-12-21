<?php

use App\Models\Membership;
use App\Models\User;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Delivery\Actions\CreateProject;
use Modules\Sales\Actions\CreateAccount;

it('pages tasks and applies only the previewed successor schedule', function () {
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

    $p = app(CreateProject::class)->handle($org, $actor, ['account_id' => $account->id, 'manager_id' => $actor->id, 'contract_id' => null, 'code' => 'TEST', 'name' => 'Test', 'status' => 'active', 'currency' => 'XOF', 'starts' => '2026-01-01', 'ends' => '2026-04-01']);
    $url = '/work/'.$org->slug.'/delivery';
    $work = $url.'/work/'.$p->id;
    $this->actingAs($founder);
    foreach (['First', 'Second', 'Third', 'Unlinked'] as $i => $title) {
        $this->post($url.'/desk/projects/'.$p->id.'/tasks', ['title' => $title, 'lane' => 'To do', 'points' => 2, 'priority' => 'High', 'ends' => '2026-01-0'.(1 + $i)])->assertSessionHasNoErrors();
    }
    [$a,$b,$c,$d] = $p->tasks()->reorder('id')->get()->all();
    foreach ([[$a, $b, 'FS', 1], [$b, $c, 'SS', 2]] as [$from,$to,$type,$lag]) {
        $this->post($url.'/tasks/'.$to->id.'/dependencies', ['predecessor_id' => $from->id, 'lag_days' => $lag, 'dependency_type' => $type])->assertSessionHasNoErrors();
    }
    $view = $url.'?tab=work&project='.$p->id;
    $this->get($view.'&layout=list&table='.urlencode(json_encode(['page' => 2, 'perPage' => 1, 'filters' => ['priority' => ['High']]])))->assertInertia(fn ($page) => $page->where('work.page.state.total', 4)->where('work.page.ids.0', (string) $b->id)->has('work.rows', 1));
    $preview = $view.'&layout=timeline&moveTask='.$a->id.'&moveDays=3';
    $this->post($work, ['task' => $c->id, 'fixed' => true])->assertSessionHasNoErrors();
    $this->get($preview)->assertInertia(fn ($page) => $page->has('work.preview.error'));
    $this->post($work, ['task' => $c->id, 'fixed' => false])->assertSessionHasNoErrors();
    $response = $this->get($preview);
    $response->assertInertia(fn ($page) => $page->has('work.preview.changes', 3)->where('work.preview.changes.'.$c->id.'.1', '2026-01-08'));
    $token = $response->inertiaProps('work.preview.token');
    $this->post($work, ['move' => $token])->assertSessionHasNoErrors();
    expect($a->refresh()->ends->toDateString())->toBe('2026-01-04')->and($b->refresh()->ends->toDateString())->toBe('2026-01-06')->and($c->refresh()->ends->toDateString())->toBe('2026-01-08')->and($d->refresh()->ends->toDateString())->toBe('2026-01-04');
    $this->post($work, ['move' => $token])->assertSessionHasErrors('move');
    $this->post($work, ['move' => $token, 'undo' => true])->assertSessionHasNoErrors();
    expect($a->refresh()->ends->toDateString())->toBe('2026-01-01')->and($b->refresh()->ends->toDateString())->toBe('2026-01-02')->and($c->refresh()->ends->toDateString())->toBe('2026-01-03');
});
