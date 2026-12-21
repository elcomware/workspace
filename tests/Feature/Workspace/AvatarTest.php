<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Models\User;
use App\Support\PeopleDirectory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

it('keeps avatars private and removes replaced files', function () {
    Storage::fake('s3');
    config(['filesystems.default' => 's3']);
    $user = User::factory()->create();
    $org = app(OrganizationProvisioning::class)->bootstrap($user, 'Avatar Studio', 'avatar-studio');
    $member = $user->memberships()->where('organization_id', $org->id)->sole();
    expect(PeopleDirectory::for($org->id)[$member->id]['avatar'])->toBeNull();
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
    $this->actingAs($user)->post('/settings/avatar', ['photo' => UploadedFile::fake()->createWithContent('avatar.png', $png)])->assertSessionHasNoErrors();
    $path = $user->refresh()->avatar_path;
    Storage::disk('s3')->assertExists($path);
    $this->get('/settings/avatar')->assertOk();
    $link = PeopleDirectory::for($org->id)[$member->id]['avatar'];
    expect($link)->toBeString();
    $response = $this->get($link)->assertOk();
    expect($response->headers->get('Cache-Control'))->toContain('immutable', 'private', 'max-age=31536000');
    $this->get('/settings/avatar?v=expired')->assertNotFound();
    $this->actingAs(User::factory()->create())->get('/settings/avatar')->assertNotFound();
    $this->get($link)->assertNotFound();
    $this->actingAs($user)->delete('/settings/avatar')->assertRedirect();
    Storage::disk('s3')->assertMissing($path);
    expect(PeopleDirectory::for($org->id)[$member->id]['avatar'])->toBeNull();
    $this->get($link)->assertNotFound();
});
