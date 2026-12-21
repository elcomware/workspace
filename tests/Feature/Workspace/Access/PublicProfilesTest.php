<?php

use App\Contracts\Access\OrganizationContactDetails;
use App\Contracts\Access\OrganizationProvisioning;
use App\Models\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\put;

it('publishes ordered custom profiles and keeps drafts and unsafe links out of the footer', function () {
    $owner = User::factory()->create();
    $org = app(OrganizationProvisioning::class)->bootstrap($owner, 'Studio', 'elcomware-studio');
    $path = '/work/elcomware-studio/access/contact';
    $details = app(OrganizationContactDetails::class);
    actingAs($owner);
    $contact = ['organisation' => 'Studio', 'github' => 'https://github.com/studio'];
    put($path, compact('contact') + ['publish' => true])->assertSessionHasNoErrors();
    $legacy = ['label' => 'GitHub', 'url' => $contact['github']];
    expect($details->published($org->id)?->socials)->toBe([$legacy]);
    $links = [['label' => 'Mastodon', 'url' => 'https://social.example.org/@studio'], $legacy];
    $save = fn (array $socials, bool $publish) => put($path, ['contact' => ['organisation' => 'Studio'], 'socials' => $socials, 'publish' => $publish]);
    $save($links, false)->assertSessionHasNoErrors();
    get('/work/elcomware-studio/access')->assertInertia(fn ($page) => $page->where('contact.draft.socials', $links)->where('contact.published.socials', [$legacy]));
    $save($links, true)->assertSessionHasNoErrors();
    get('/en/')->assertInertia(fn ($page) => $page->where('contact.socials', $links));
    foreach (['javascript:alert(1)', 'https://user:pwd@example.org/page', 'http://example.org/'] as $url) {
        $save([['label' => 'Profile', 'url' => $url]], true)->assertSessionHasErrors();
    }
    expect($details->published($org->id)?->socials)->toBe($links);
    $save([], true)->assertSessionHasNoErrors();
    expect($details->published($org->id)?->socials)->toBe([]);
    actingAs(User::factory()->create());
    $save($links, true)->assertNotFound();
    expect($details->published($org->id)?->socials)->toBe([]);
});
