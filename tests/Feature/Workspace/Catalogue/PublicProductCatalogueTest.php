<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Contracts\Publishing\PublishedEntry;
use App\Contracts\Publishing\PublishedOffers;
use App\Models\User;
use Modules\Catalogue\Models\Offer;

it('publishes an explicit product category without turning a draft or legacy service into a product', function () {
    $owner = User::factory()->create();
    $org = app(OrganizationProvisioning::class)->bootstrap($owner, 'Product Studio', 'product-studio');
    config(['app.public_site_organization' => $org->slug, 'app.url' => 'https://public.example.test', 'inertia.ssr.enabled' => false]);
    $this->withoutVite();
    $this->actingAs($owner);
    $url = '/work/product-studio/catalogue/entries';
    $copy = [
        'en' => ['title' => 'Synthetic design resource', 'summary' => 'Published summary', 'body' => 'One sample'],
        'fr' => ['title' => 'Ressource synthétique', 'summary' => 'Résumé publié', 'body' => 'Un exemple'],
        'service' => 'identity', 'image' => 'kit', 'icon' => 'book', 'price' => 10000,
    ];
    $this->post($url, ['content' => [...$copy, 'product_category' => 'books-guides'], 'action' => 'publish'])->assertSessionHasNoErrors();
    $offer = Offer::query()->sole();
    expect($offer->published_content['product_category'] ?? null)->toBe('books-guides');
    $publicId = str_replace('_', '-', $offer->code);
    $publication = $offer->purchase_publication_token;
    $this->put($url.'/'.$offer->id, ['content' => [...$copy, 'product_category' => 'software'], 'action' => 'draft'])->assertSessionHasNoErrors();
    expect($offer->refresh()->draft_content['product_category'])->toBe('software')
        ->and($offer->published_content['product_category'])->toBe('books-guides')
        ->and($offer->purchase_publication_token)->toBe($publication);
    $this->put($url.'/'.$offer->id, ['content' => [...$copy, 'product_category' => 'unknown'], 'action' => 'publish'])->assertSessionHasErrors('content.product_category');
    $this->get('/en/products/')->assertOk()->assertInertia(fn ($page) => $page->component('site/products')
        ->where('catalogue.0.id', $publicId)->where('catalogue.0.category', 'books-guides')
        ->where('catalogue.0.title', 'Synthetic design resource')->missing('catalogue.0.draft')->missing('catalogue.0.catalogueId'));
    $this->get('/fr/offers/'.$publicId.'/')->assertOk()->assertInertia(fn ($page) => $page->component('site/offer')
        ->where('offer.category', 'books-guides')->where('offer.title', 'Ressource synthétique')->where('offer.price', 10000));
    $this->put($url.'/'.$offer->id, ['content' => $copy, 'action' => 'publish'])->assertSessionHasNoErrors();
    expect($offer->refresh()->purchase_publication_token)->not->toBe($publication);
    expect($offer->publications()->latest('id')->firstOrFail()->content['product_category'])->toBe('books-guides');
    $this->get('/en/products/')->assertInertia(fn ($page) => $page->where('catalogue.0.category', null));
    $this->put($url.'/'.$offer->id, ['content' => $copy, 'action' => 'hide'])->assertSessionHasNoErrors();
    $this->get('/en/products/')->assertOk()->assertInertia(fn ($page) => $page->has('catalogue', 0));
});

it('projects only localized, unique bound published catalogue aliases without inventing prices or categories', function () {
    $owner = User::factory()->create();
    $org = app(OrganizationProvisioning::class)->bootstrap($owner, 'Public Store', 'public-store');
    config(['app.public_site_organization' => $org->slug, 'app.url' => 'https://public.example.test']);
    $this->withoutVite();
    $copy = ['en' => ['title' => 'Actual item', 'summary' => 'Only approved copy'], 'fr' => ['title' => ''], 'service' => 'technology', 'price' => 0, 'product_category' => 'invalid', 'image' => 'untrusted'];
    $mock = Mockery::mock(PublishedOffers::class);
    $mock->shouldReceive('entries')->with($org->id)->twice()->andReturn([
        new PublishedEntry('actual', 'offer', '2026-01-01', $copy, 1),
        new PublishedEntry('ambiguous', 'offer', '2026-01-01', $copy, 2),
        new PublishedEntry('ambiguous', 'offer', '2026-01-01', $copy, 3),
        new PublishedEntry('unbound', 'offer', '2026-01-01', $copy),
        new PublishedEntry('unsafe_alias', 'offer', '2026-01-01', $copy, 4),
    ]);
    app()->instance(PublishedOffers::class, $mock);
    $this->get('/en/products/')->assertOk()->assertSee('<link rel="canonical" href="https://public.example.test/en/products/">', false)
        ->assertInertia(fn ($page) => $page->component('site/products')->has('catalogue', 1)
            ->where('catalogue.0.id', 'actual')->where('catalogue.0.price', null)->where('catalogue.0.category', null)
            ->where('catalogue.0.image', null)->missing('catalogue.0.catalogueId'));
    $this->get('/fr/products/')->assertOk()->assertInertia(fn ($page) => $page->has('catalogue', 0));
});
