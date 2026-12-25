<?php

use App\Contracts\Catalogue\DigitalAccessWindow;
use App\Contracts\Catalogue\FulfilmentKind;
use App\Contracts\Catalogue\PreparedDigitalOffer;
use App\Contracts\Catalogue\PurchaseMode;
use App\Contracts\Catalogue\PurchaseSnapshot;
use App\Contracts\Commerce\DigitalCapability;
use App\Contracts\Commerce\DigitalRelease;
use App\Contracts\Sales\NullAcceptedDigitalOrders;

function purchaseFingerprintFixture(string $total = '1000.0000', string $terms = 'Exact terms', string $publication = 'publication-1', FulfilmentKind $kind = FulfilmentKind::Template): PurchaseSnapshot
{
    return new PurchaseSnapshot(1, 2, 3, 'test-offer', 'Test', 'Essai', PurchaseMode::Digital, $kind, 4, 'XOF', 0,
        $total, '0.0000', '0.0000', $total, 'test-tax', 'v1', $terms, 'Conditions exactes', 'Scope', 'Périmètre', $publication, '2026-01-01', null);
}

it('binds exact version, price, terms and release to a stable v1 intent digest', function () {
    $release = new DigitalRelease(6, 2, 7, 8, 2, str_repeat('a', 64), 100, 'application/pdf', 'Version 2');
    $original = new PreparedDigitalOffer(purchaseFingerprintFixture(), $release, null, null, null, null);
    $same = new PreparedDigitalOffer(purchaseFingerprintFixture(), $release, null, null, null, null);
    $newPrice = new PreparedDigitalOffer(purchaseFingerprintFixture('1001.0000'), $release, null, null, null, null);
    $newTerms = new PreparedDigitalOffer(purchaseFingerprintFixture(terms: 'Different terms'), $release, null, null, null, null);
    $newPublication = new PreparedDigitalOffer(purchaseFingerprintFixture(publication: 'publication-2'), $release, null, null, null, null);
    $newRelease = new PreparedDigitalOffer(purchaseFingerprintFixture(), new DigitalRelease(6, 2, 7, 8, 2, str_repeat('b', 64), 100, 'application/pdf', 'Version 2'), null, null, null, null);
    $digest = $original->intentFingerprint();
    expect($digest)->toBe('228199124a369edd3d2413b7e91119ca8caf605ef4eedc2f5903d7807817f3eb')
        ->and($same->intentFingerprint())->toBe($digest)
        ->and($newPrice->intentFingerprint())->not->toBe($digest)
        ->and($newTerms->intentFingerprint())->not->toBe($digest)
        ->and($newPublication->intentFingerprint())->not->toBe($digest)
        ->and($newRelease->intentFingerprint())->not->toBe($digest);
});

it('binds capability version, duration, output format and quota independently', function () {
    $premium = new DigitalCapability(FulfilmentKind::Premium, 'tool', 'v1', 'Test tool', 90, []);
    $purchase = purchaseFingerprintFixture(kind: FulfilmentKind::Premium);
    expect((new PreparedDigitalOffer($purchase, null, $premium, 30, null, null))->intentFingerprint())
        ->not->toBe((new PreparedDigitalOffer($purchase, null, $premium, 31, null, null))->intentFingerprint())
        ->not->toBe((new PreparedDigitalOffer($purchase, null, new DigitalCapability(FulfilmentKind::Premium, 'tool', 'v2', 'Test tool', 90, []), 30, null, null))->intentFingerprint());
    $generation = new DigitalCapability(FulfilmentKind::Generation, 'tool', 'v1', 'Test tool', null, ['pdf', 'docx']);
    $purchase = purchaseFingerprintFixture(kind: FulfilmentKind::Generation);
    expect((new PreparedDigitalOffer($purchase, null, $generation, null, 'pdf', 1))->intentFingerprint())
        ->not->toBe((new PreparedDigitalOffer($purchase, null, $generation, null, 'docx', 1))->intentFingerprint())
        ->not->toBe((new PreparedDigitalOffer($purchase, null, $generation, null, 'pdf', 2))->intentFingerprint());
});

it('does not invent digital accepted order authority when module is absent', function () {
    expect((new NullAcceptedDigitalOrders)->find(1, 1))->toBeNull();
});

it('pins explicit v2 access terms without changing the historical v1 protocol', function () {
    $release = new DigitalRelease(6, 2, 7, 8, 2, str_repeat('a', 64), 100, 'application/pdf', 'Version 2');
    $purchase = purchaseFingerprintFixture();
    $v1 = new PreparedDigitalOffer($purchase, $release, null, null, null, null);
    $finite = new DigitalAccessWindow('verified_settlement', 30, false);
    $forever = new DigitalAccessWindow('verified_settlement', null, true);
    $v2 = new PreparedDigitalOffer($purchase, $release, null, null, null, null, $finite);
    expect($v2->intentFingerprint())->not->toBe($v1->intentFingerprint())
        ->not->toBe((new PreparedDigitalOffer($purchase, $release, null, null, null, null, $forever))->intentFingerprint())
        ->and($finite->validFor(FulfilmentKind::Template, null))->toBeTrue()
        ->and($forever->validFor(FulfilmentKind::Premium, 30))->toBeFalse()
        ->and(DigitalAccessWindow::read([...$finite->facts(), 'durationDays' => '30'], FulfilmentKind::Template, null))->toBeNull();
});
