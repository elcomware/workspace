<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('encrypts workspace history and rotates it when the actor changes', function () {
    $user = User::factory()->create();
    app(OrganizationProvisioning::class)->bootstrap($user, 'Private history', 'private-history');
    $headers = ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) (new HandleInertiaRequests)->version(Request::create('/dashboard')), 'Accept' => 'text/html, application/xhtml+xml'];
    $this->get('/login', $headers)->assertOk()->assertJsonPath('clearHistory', true);
    $this->actingAs($user)->get('/dashboard?view=mine', $headers)->assertOk()
        ->assertJsonPath('encryptHistory', true)->assertJsonPath('clearHistory', true);
    $this->get('/work/private-history/my-work/calendar', $headers)->assertOk()
        ->assertJsonPath('encryptHistory', true)->assertJsonMissingPath('clearHistory');
    $this->post('/logout')->assertRedirect();
    $this->get('/login', $headers)->assertOk()->assertJsonPath('clearHistory', true);
});
