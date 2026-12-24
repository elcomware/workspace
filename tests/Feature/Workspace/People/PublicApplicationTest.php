<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Illuminate\Http\Request;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Models\Unit;
use Modules\People\Actions\CreatePosition;
use Modules\People\Actions\OpenVacancy;
use Modules\People\Models\Application;
use Modules\People\Services\PeopleDashboardData;

it('validates the public application and shows experience and portfolio in hiring', function () {
    config(['app.public_site_organization' => 'careers-studio']);
    $founder = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($founder, 'Careers Studio', 'careers-studio', 'XOF');
    $actor = $founder->memberships()->where('organization_id', $org->id)->firstOrFail();
    $unit = Unit::create([
        'organization_id' => $org->id, 'name' => 'Engineering', 'kind' => 'department', 'code' => 'ENG',
    ]);
    $position = app(CreatePosition::class)->handle($org, $actor, [
        'unit_id' => $unit->id, 'title' => 'Engineer', 'grade' => 'L5',
        'reports_to_id' => null, 'description' => 'Architecture and delivery.',
    ]);
    $vacancy = app(OpenVacancy::class)->handle($org, $actor, [
        'position_id' => $position->id, 'closes_at' => null, 'status' => 'open',
    ]);

    $form = ['job' => $vacancy->id, 'name' => 'Amina Demo', 'email' => 'amina@example.org'];
    $this->postJson('/en/careers/apply', $form)->assertUnprocessable()->assertJsonValidationErrors('note');
    $this->postJson('/fr/careers/apply', $form + [
        'note' => str_repeat('a', 1801), 'reference' => str_repeat('b', 251),
    ])->assertUnprocessable()->assertJsonValidationErrors(['note', 'reference']);
    expect(Application::count())->toBe(0);

    $form += ['note' => 'J’ai conçu un site accessible.', 'reference' => 'Projet 42'];
    $this->postJson('/fr/careers/apply', $form)->assertCreated()->assertJson(['ok' => true]);
    $this->postJson('/en/careers/apply', ['note' => 'Replacement'] + $form)->assertCreated();
    expect(Application::sole()->message)->toBeNull();

    $desk = app(PeopleDashboardData::class)->forOrganization($org, $actor);
    expect($desk['candidates'])->toHaveCount(1)
        ->and($desk['candidates'][0])->toMatchArray([
            'experience' => $form['note'], 'portfolio' => $form['reference'],
        ]);
});

it('identifies only the standard hiring sequence for interface translation', function () {
    config(['app.public_site_organization' => 'careers-studio']);
    $founder = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($founder, 'Careers Studio', 'careers-studio', 'XOF');
    $actor = $founder->memberships()->where('organization_id', $org->id)->firstOrFail();
    $unit = Unit::create([
        'organization_id' => $org->id, 'name' => 'Engineering', 'kind' => 'department', 'code' => 'ENG',
    ]);
    $position = app(CreatePosition::class)->handle($org, $actor, [
        'unit_id' => $unit->id, 'title' => 'Service designer', 'grade' => 'L5',
        'reports_to_id' => null, 'description' => 'Published content remains unchanged.',
    ]);
    $vacancy = app(OpenVacancy::class)->handle($org, $actor, [
        'position_id' => $position->id, 'closes_at' => null, 'status' => 'open',
    ]);
    $headers = [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) (new HandleInertiaRequests)->version(Request::create('/fr/careers/')),
    ];
    $this->get('/fr/careers/', $headers)->assertOk()
        ->assertJsonPath('props.vacancies.0.title', 'Service designer')
        ->assertJsonPath('props.vacancies.0.stages', ['Screening', 'Interview', 'Offer'])
        ->assertJsonPath('props.vacancies.0.standardStages', true);
    $vacancy->stages()->where('position', 2)->update(['name' => 'Custom conversation']);
    $this->get('/fr/careers/', $headers)->assertOk()
        ->assertJsonPath('props.vacancies.0.stages', ['Screening', 'Custom conversation', 'Offer'])
        ->assertJsonPath('props.vacancies.0.standardStages', false);
});
