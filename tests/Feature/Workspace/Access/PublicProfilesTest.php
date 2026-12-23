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
    get('/')->assertInertia(fn ($page) => $page->where('contact.socials', $links));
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

it('keeps setup placeholders in the staff contact editor rather than the public directory', function () {
    $owner = User::factory()->create();
    $org = app(OrganizationProvisioning::class)->bootstrap($owner, 'Studio', 'elcomware-studio');
    config(['app.public_site_organization' => $org->slug]);
    actingAs($owner);
    $path = '/work/elcomware-studio/access/contact';
    $contact = ['organisation' => 'Studio', 'address' => "[Street address]\n[PO Box] · Lomé, Togo", 'phone' => '+228 XX XX XX XX', 'email' => 'contact@elcomware.example'];
    put($path, compact('contact') + ['publish' => true])->assertSessionHasNoErrors();
    get('/work/elcomware-studio/access')->assertInertia(fn ($page) => $page->where('contact.published.address', $contact['address'])->where('contact.published.phone', $contact['phone'])->where('contact.published.email', $contact['email']));
    foreach (['en', 'fr'] as $language) {
        get($language === 'en' ? '/' : '/fr/')->assertInertia(fn ($page) => $page->where('contact.address', 'Lomé, Togo')->where('contact.phone', '')->where('contact.email', ''));
    }
    $updated = ['organisation' => 'Studio', 'address' => "Avenue de la Paix\nLomé, Togo", 'phone' => '+228 90 12 34 56', 'email' => 'hello@example.org'];
    put($path, ['contact' => $updated, 'publish' => false])->assertSessionHasNoErrors();
    get('/fr/')->assertInertia(fn ($page) => $page->where('contact.address', 'Lomé, Togo')->where('contact.phone', '')->where('contact.email', ''));
    put($path, ['contact' => $updated, 'publish' => true])->assertSessionHasNoErrors();
    get('/fr/')->assertInertia(fn ($page) => $page->where('contact.address', $updated['address'])->where('contact.phone', $updated['phone'])->where('contact.email', $updated['email']));
});
