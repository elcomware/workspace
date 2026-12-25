<?php

use App\Contracts\Access\LegalEntities;
use App\Contracts\Catalogue\PreparedDigitalOffers;
use App\Contracts\Commerce\VerifiedEmailFingerprint;
use App\Contracts\Media\MediaSpaceDefinition;
use App\Contracts\Media\MediaSpaces;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Catalogue\Actions\PublishPurchasePolicy;
use Modules\Catalogue\Actions\SaveOfferEntry;
use Modules\Catalogue\Actions\SavePurchasePolicyDraft;
use Modules\Catalogue\Actions\ToggleOfferStatus;
use Modules\Catalogue\Models\Offer;
use Modules\Media\Actions\ApproveDigitalRelease;
use Modules\Media\Models\MediaLibrary;
use Modules\Media\Models\MediaRight;
use Modules\Media\Models\MediaScan;
use Modules\Media\Models\MediaVersion;
use Modules\Media\Services\LibraryIngest;
use Modules\Portal\Models\CommerceGuestChallenge;
use Modules\Portal\Notifications\CommerceGuestVerification;
use Modules\Portal\Services\CommerceGuestChallenges;
use Modules\Portal\Services\CommerceGuestRegistration;

beforeEach(function () {
    config(['app.key' => 'base64:'.base64_encode(random_bytes(32)), 'workspace.commerce_guest_verification' => false]);
    Notification::fake();
});

it('requests generic guest proof for existing and unknown addresses without creating or looking up buyer accounts', function () {
    [$org, , $offer] = guestCommerceFixture('guest-request');
    $existing = User::factory()->create(['email' => 'existing-guest@example.test']);
    $code = str_replace('_', '-', $offer->code);
    $prepared = app(PreparedDigitalOffers::class)->find($org->id, $code, 'XOF', today()->toDateString());
    expect($prepared)->not->toBeNull();
    $digest = $prepared->intentFingerprint();
    $service = app(CommerceGuestChallenges::class);
    $first = (string) Str::uuid();
    $service->request($org, $first, $code, 'XOF', $digest, $existing->email, 'en', '198.51.100.11');
    expect(CommerceGuestChallenge::count())->toBe(0);
    Notification::assertNothingSent();
    config(['workspace.commerce_guest_verification' => true]);
    $counts = collect(['users', 'accounts', 'contacts', 'memberships', 'portal_access', 'sales_orders'])->mapWithKeys(fn (string $table): array => [$table => DB::table($table)->count()]);
    $userLookups = 0;
    DB::listen(function ($query) use (&$userLookups): void {
        if (preg_match('/\b(?:from|join)\s+["`]?users["`]?\b/i', $query->sql) === 1) {
            $userLookups++;
        }
    });
    $service->request($org, $first, $code, 'XOF', $digest, 'EXISTING-GUEST@example.test', 'en', '198.51.100.11');
    $second = (string) Str::uuid();
    $service->request($org, $second, $code, 'XOF', $digest, 'new-guest@example.test', 'fr', '198.51.100.12');
    expect($userLookups)->toBe(0);
    Notification::assertSentOnDemandTimes(CommerceGuestVerification::class, 2);
    $row = CommerceGuestChallenge::where('review_id', $first)->sole();
    expect($row->email_destination)->toBe($existing->email)
        ->and(DB::table('commerce_guest_challenges')->where('id', $row->id)->value('email_destination'))->not->toBe($existing->email)
        ->and($row->email_fingerprint)->toBe(VerifiedEmailFingerprint::for($existing->email))
        ->and($row->toArray())->not->toHaveKey('email_destination')
        ->and($row->toArray())->not->toHaveKey('token_hash');
    foreach ($counts as $table => $count) {
        expect(DB::table($table)->count())->toBe($count);
    }
    expect(json_encode(DB::table('audit_events')->where('action', 'like', 'commerce.guest%')->get(), JSON_THROW_ON_ERROR))->not->toContain($existing->email, 'new-guest@example.test');
});

it('consumes only exact one-time email proof and leaves a bounded private session without authenticating or creating any user', function () {
    [$org, , $offer] = guestCommerceFixture('guest-proof');
    config(['workspace.commerce_guest_verification' => true]);
    $code = str_replace('_', '-', $offer->code);
    $prepared = app(PreparedDigitalOffers::class)->find($org->id, $code, 'XOF', today()->toDateString());
    expect($prepared)->not->toBeNull();
    $review = (string) Str::uuid();
    $service = app(CommerceGuestChallenges::class);
    $email = 'proof-guest@example.test';
    $service->request($org, $review, $code, 'XOF', $prepared->intentFingerprint(), $email, 'en', '198.51.100.13');
    $row = CommerceGuestChallenge::sole();
    $notice = guestChallengeNotification($row->challenge_id, $email);
    expect($notice)->toBeInstanceOf(ShouldBeEncrypted::class)->and($notice->afterCommit)->toBeTrue();
    $token = $notice->proofToken();
    expect($row->token_hash)->toBe(hash('sha256', $token))->and(json_encode($notice, JSON_THROW_ON_ERROR))->not->toContain($token);
    $recipient = (new AnonymousNotifiable)->route('mail', $email);
    expect($notice->shouldSend($recipient, 'mail'))->toBeTrue()
        ->and($notice->shouldSend((new AnonymousNotifiable)->route('mail', 'other@example.test'), 'mail'))->toBeFalse();
    $foreign = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Other seller', 'guest-foreign', 'XOF');
    expect($service->verify($foreign, $review, $row->challenge_id, $token, '198.51.100.13'))->toBeNull();
    $users = User::count();
    expect($service->verify($org, (string) Str::uuid(), $row->challenge_id, $token, '198.51.100.13'))->toBeNull()
        ->and($service->verify($org, $review, $row->challenge_id, str_repeat('1', 64), '198.51.100.13'))->toBeNull();
    $proof = $service->verify($org, $review, $row->challenge_id, $token, '198.51.100.13');
    expect($proof)->not->toBeNull()
        ->and($proof->challengeId)->toBe($row->challenge_id)
        ->and(json_encode($proof, JSON_THROW_ON_ERROR))->not->toContain($proof->sessionSecret())
        ->and($row->refresh()->session_hash)->toBe(hash('sha256', $proof->sessionSecret()))
        ->and($row->token_hash)->toBeNull()
        ->and($service->verify($org, $review, $row->challenge_id, $token, '198.51.100.13'))->toBeNull()
        ->and($notice->shouldSend($recipient, 'mail'))->toBeFalse()
        ->and($service->currentProof($org, $review, $row->challenge_id, str_repeat('2', 64)))->toBeFalse()
        ->and($service->currentProof($foreign, $review, $row->challenge_id, $proof->sessionSecret()))->toBeFalse()
        ->and($service->currentProof($org, $review, $row->challenge_id, $proof->sessionSecret()))->toBeTrue()
        ->and(User::count())->toBe($users);
    expect(Auth::guard('web')->check())->toBeFalse();
    Carbon::setTestNow(now()->addMinutes(15));
    try {
        expect($service->currentProof($org, $review, $row->challenge_id, $proof->sessionSecret()))->toBeFalse();
    } finally {
        Carbon::setTestNow();
    }
    expect(fn () => $row->forceFill(['snapshot_digest' => str_repeat('f', 64)])->save())->toThrow(LogicException::class);
    $migration = require base_path('Modules/Portal/database/migrations/2026_12_25_055000_create_commerce_guest_challenges.php');
    expect(fn () => $migration->down())->toThrow(RuntimeException::class);
});

it('supersedes a prior review challenge and denies stale commercial source or rotated private identity key', function () {
    [$org, $staff, $offer] = guestCommerceFixture('guest-resend');
    config(['workspace.commerce_guest_verification' => true]);
    $code = str_replace('_', '-', $offer->code);
    $prepared = app(PreparedDigitalOffers::class)->find($org->id, $code, 'XOF', today()->toDateString());
    expect($prepared)->not->toBeNull();
    $digest = $prepared->intentFingerprint();
    $service = app(CommerceGuestChallenges::class);
    $review = (string) Str::uuid();
    $email = 'resend-guest@example.test';
    $service->request($org, $review, $code, 'XOF', $digest, $email, 'fr', '198.51.100.14');
    $old = CommerceGuestChallenge::sole();
    $oldNotice = guestChallengeNotification($old->challenge_id, $email);
    $service->request($org, $review, $code, 'XOF', $digest, $email, 'fr', '198.51.100.14');
    $new = CommerceGuestChallenge::whereNull('superseded_at')->sole();
    $notice = guestChallengeNotification($new->challenge_id, $email);
    expect($old->refresh()->superseded_at)->not->toBeNull()->and($old->email_destination)->toBeNull()
        ->and($service->verify($org, $review, $old->challenge_id, $oldNotice->proofToken(), '198.51.100.14'))->toBeNull();
    $recipient = (new AnonymousNotifiable)->route('mail', $email);
    expect($oldNotice->shouldSend($recipient, 'mail'))->toBeFalse();
    $key = config('app.key');
    config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
    expect($notice->shouldSend($recipient, 'mail'))->toBeFalse()
        ->and($service->verify($org, $review, $new->challenge_id, $notice->proofToken(), '198.51.100.14'))->toBeNull();
    config(['app.key' => $key]);
    app(ToggleOfferStatus::class)->handle($org, $staff, $offer);
    expect($notice->shouldSend($recipient, 'mail'))->toBeFalse()
        ->and($service->verify($org, $review, $new->challenge_id, $notice->proofToken(), '198.51.100.14'))->toBeNull();
    $service->request($org, (string) Str::uuid(), $code, 'XOF', $digest, $email, 'fr', '198.51.100.14');
    expect(CommerceGuestChallenge::count())->toBe(2);
});

it('bounds repeated mail requests by keyed normalized recipient without returning account status', function () {
    [$org, , $offer] = guestCommerceFixture('guest-throttle');
    config(['workspace.commerce_guest_verification' => true]);
    $code = str_replace('_', '-', $offer->code);
    $prepared = app(PreparedDigitalOffers::class)->find($org->id, $code, 'XOF', today()->toDateString());
    expect($prepared)->not->toBeNull();
    for ($i = 0; $i < 5; $i++) {
        app(CommerceGuestChallenges::class)->request($org, (string) Str::uuid(), $code, 'XOF', $prepared->intentFingerprint(), $i % 2 === 0 ? 'Rate-Guest@example.test' : 'rate-guest@example.test', 'en', '198.51.100.15');
    }
    expect(CommerceGuestChallenge::count())->toBe(4);
    Notification::assertSentOnDemandTimes(CommerceGuestVerification::class, 4);
});

function guestChallengeNotification(string $challengeId, string $email): CommerceGuestVerification
{
    $found = null;
    Notification::assertSentOnDemand(CommerceGuestVerification::class, function (CommerceGuestVerification $notice, array $channels, AnonymousNotifiable $recipient) use ($challengeId, $email, &$found): bool {
        if ($notice->challengeId === $challengeId && $recipient->routeNotificationFor('mail') === $email) {
            $found = $notice;

            return true;
        }

        return false;
    });

    return $found ?? throw new LogicException('Synthetic verification not found.');
}

/** @return array{Organization,Membership,Offer,int} */
function guestCommerceFixture(string $slug): array
{
    Storage::fake('local');
    $owner = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($owner, 'Synthetic seller', $slug, 'XOF');
    $actor = Membership::where('organization_id', $org->id)->where('user_id', $owner->id)->sole();
    $libraryId = app(MediaSpaces::class)->ensureSpace($org->id, $actor->id, new MediaSpaceDefinition('commerce-releases', 'Private release files', 'catalogue'));
    $library = MediaLibrary::findOrFail($libraryId);
    $ingest = app(LibraryIngest::class);
    $item = $ingest->file($org, $library, 'Packages', $actor, 'Guide', 'guide.txt', 'Synthetic download')['item'];
    $evidence = $ingest->file($org, $library, 'Rights', $actor, 'Rights evidence', 'evidence.txt', 'Synthetic rights review')['item'];
    $version = MediaVersion::findOrFail($item->current_version_id);
    $evidenceVersion = MediaVersion::findOrFail($evidence->current_version_id);
    foreach ([$version->asset_id, $evidenceVersion->asset_id] as $assetId) {
        MediaScan::create(['organization_id' => $org->id, 'asset_id' => $assetId, 'engine' => 'fixture-engine', 'signature_version' => 'fixture-signatures', 'result' => 'clean', 'scanned_at' => now()]);
    }
    $right = MediaRight::create(['organization_id' => $org->id, 'version_id' => $version->id, 'rights_holder' => 'Synthetic rightsholder', 'license' => 'Synthetic licence', 'permitted_use' => 'Commercial distribution confirmed by fixture', 'public_use' => false, 'evidence_id' => $evidenceVersion->asset_id, 'starts' => today()->toDateString()]);
    $release = app(ApproveDigitalRelease::class)->handle($org, $actor, $version->id, $right->id, 'Edition 1', true);
    $offer = app(SaveOfferEntry::class)->handle($org, $actor, null, ['service' => 'technology', 'price' => 1000, 'en' => ['title' => 'Synthetic download'], 'fr' => ['title' => 'Téléchargement test']], 'publish');
    $terms = ['mode' => 'digital', 'fulfilment' => 'template', 'access_window' => 'non_expiring', 'release_id' => $release->id, 'seller_id' => app(LegalEntities::class)->primary($org->id)?->id, 'currency' => 'XOF', 'minor_units' => 0, 'net' => '1000', 'tax_rate' => '0', 'tax_policy' => 'Synthetic policy', 'terms_version' => 'test-v1', 'terms_en' => 'Test terms', 'terms_fr' => 'Conditions test', 'scope_en' => 'Test scope', 'scope_fr' => 'Périmètre test', 'effective_from' => today()->subDay()->toDateString(), 'effective_to' => today()->addDays(5)->toDateString()];
    $draft = app(SavePurchasePolicyDraft::class)->handle($org, $actor, $offer, $terms, null);
    app(PublishPurchasePolicy::class)->handle($org, $actor, $offer, $draft->id);

    return [$org, $actor, $offer, $release->id];
}

it('rejects expired mail proof and never issues a guest challenge while signed in', function () {
    [$org, , $offer] = guestCommerceFixture('guest-expiry');
    config(['workspace.commerce_guest_verification' => true]);
    $code = str_replace('_', '-', $offer->code);
    $prepared = app(PreparedDigitalOffers::class)->find($org->id, $code, 'XOF', today()->toDateString());
    expect($prepared)->not->toBeNull();
    $review = (string) Str::uuid();
    $service = app(CommerceGuestChallenges::class);
    $email = 'expiry-guest@example.test';
    $signed = User::factory()->create();
    Auth::guard('web')->setUser($signed);
    $service->request($org, $review, $code, 'XOF', $prepared->intentFingerprint(), $email, 'en', '198.51.100.16');
    expect(CommerceGuestChallenge::count())->toBe(0);
    Notification::assertNothingSent();
    Auth::guard('web')->forgetUser();
    $service->request($org, $review, $code, 'XOF', $prepared->intentFingerprint(), $email, 'en', '198.51.100.16');
    $row = CommerceGuestChallenge::sole();
    $notice = guestChallengeNotification($row->challenge_id, $email);
    Carbon::setTestNow(now()->addMinutes(30));
    try {
        expect($notice->shouldSend((new AnonymousNotifiable)->route('mail', $email), 'mail'))->toBeFalse()
            ->and($service->verify($org, $review, $row->challenge_id, $notice->proofToken(), '198.51.100.16'))->toBeNull();
    } finally {
        Carbon::setTestNow();
    }
});

it('fails closed when encrypted transient delivery evidence becomes unreadable', function () {
    [$org, , $offer] = guestCommerceFixture('guest-corrupt');
    config(['workspace.commerce_guest_verification' => true]);
    $code = str_replace('_', '-', $offer->code);
    $prepared = app(PreparedDigitalOffers::class)->find($org->id, $code, 'XOF', today()->toDateString());
    expect($prepared)->not->toBeNull();
    $review = (string) Str::uuid();
    $email = 'corrupt-guest@example.test';
    $service = app(CommerceGuestChallenges::class);
    $service->request($org, $review, $code, 'XOF', $prepared->intentFingerprint(), $email, 'en', '198.51.100.17');
    $row = CommerceGuestChallenge::sole();
    $notice = guestChallengeNotification($row->challenge_id, $email);
    DB::table('commerce_guest_challenges')->where('id', $row->id)->update(['email_destination' => 'synthetic unreadable ciphertext']);
    expect($notice->shouldSend((new AnonymousNotifiable)->route('mail', $email), 'mail'))->toBeFalse()
        ->and($service->verify($org, $review, $row->challenge_id, $notice->proofToken(), '198.51.100.17'))->toBeNull();
});

it('limits proof attempts even when the subsequent token is correct', function () {
    [$org, , $offer] = guestCommerceFixture('guest-proof-throttle');
    config(['workspace.commerce_guest_verification' => true]);
    $code = str_replace('_', '-', $offer->code);
    $prepared = app(PreparedDigitalOffers::class)->find($org->id, $code, 'XOF', today()->toDateString());
    expect($prepared)->not->toBeNull();
    $review = (string) Str::uuid();
    $email = 'proof-throttle@example.test';
    $service = app(CommerceGuestChallenges::class);
    $service->request($org, $review, $code, 'XOF', $prepared->intentFingerprint(), $email, 'en', '198.51.100.18');
    $row = CommerceGuestChallenge::sole();
    $notice = guestChallengeNotification($row->challenge_id, $email);
    for ($i = 0; $i < 10; $i++) {
        expect($service->verify($org, $review, $row->challenge_id, str_repeat('1', 64), '198.51.100.18'))->toBeNull();
    }
    expect($service->verify($org, $review, $row->challenge_id, $notice->proofToken(), '198.51.100.18'))->toBeNull()
        ->and($row->refresh()->verified_at)->toBeNull();
});

it('creates only a genuinely new verified customer after proof and explicit reviewed account consent', function () {
    [$org, , $offer] = guestCommerceFixture('guest-registration');
    config(['workspace.commerce_guest_verification' => true, 'workspace.commerce_guest_registration' => false, 'workspace.commerce_guest_account_consent_version' => null]);
    $code = str_replace('_', '-', $offer->code);
    $prepared = app(PreparedDigitalOffers::class)->find($org->id, $code, 'XOF', today()->toDateString());
    expect($prepared)->not->toBeNull();
    $review = (string) Str::uuid();
    $email = 'new-customer@example.test';
    $proofService = app(CommerceGuestChallenges::class);
    $proofService->request($org, $review, $code, 'XOF', $prepared->intentFingerprint(), $email, 'fr', '198.51.100.51');
    $row = CommerceGuestChallenge::sole();
    $notice = guestChallengeNotification($row->challenge_id, $email);
    $service = app(CommerceGuestRegistration::class);
    $password = 'Synthetic-guest-password-2026';
    $version = 'synthetic-account-consent-v1';
    $counts = collect(['users', 'memberships', 'portal_access', 'accounts', 'contacts', 'sales_orders'])->mapWithKeys(fn (string $table): array => [$table => DB::table($table)->count()]);
    expect($service->register($org, $review, $row->challenge_id, str_repeat('a', 64), 'New Customer', $password, $password, $version, true))->toBeNull();
    $proof = $proofService->verify($org, $review, $row->challenge_id, $notice->proofToken(), '198.51.100.51');
    expect($proof)->not->toBeNull();
    $secret = $proof->sessionSecret();
    expect($service->register($org, $review, $row->challenge_id, $secret, 'New Customer', $password, $password, $version, true))->toBeNull();
    config(['workspace.commerce_guest_registration' => true]);
    expect($service->register($org, $review, $row->challenge_id, $secret, 'New Customer', $password, $password, $version, true))->toBeNull();
    config(['workspace.commerce_guest_account_consent_version' => $version]);
    expect($service->register($org, $review, $row->challenge_id, $secret, 'New Customer', $password, $password, $version, false))->toBeNull()
        ->and($service->register($org, $review, $row->challenge_id, $secret, 'New Customer', $password, $password, 'stale-version', true))->toBeNull();
    expect(fn () => $service->register($org, $review, $row->challenge_id, $secret, 'New Customer', 'weak', 'weak', $version, true))->toThrow(ValidationException::class);
    expect(User::count())->toBe($counts['users']);
    $result = $service->register($org, $review, $row->challenge_id, $secret, 'New Customer', $password, $password, $version, true);
    expect($result)->not->toBeNull()->and($result->outcome)->toBe('created');
    $customer = User::findOrFail($result->createdUserId);
    expect($customer->email)->toBe($email)->and($customer->hasVerifiedEmail())->toBeTrue()->and(Hash::check($password, $customer->password))->toBeTrue()
        ->and($customer->locale)->toBe('fr-TG')->and(Auth::guard('web')->check())->toBeFalse();
    $row->refresh();
    expect($row->registration_outcome)->toBe('created')->and($row->registered_user_id)->toBe($customer->id)->and($row->account_consent_version)->toBe($version)
        ->and($row->email_destination)->toBeNull()->and($row->token_hash)->toBeNull()->and($row->session_hash)->toBeNull()->and($row->sensitive_cleared_at)->not->toBeNull()
        ->and($proofService->currentProof($org, $review, $row->challenge_id, $secret))->toBeFalse();
    expect($service->register($org, $review, $row->challenge_id, $secret, 'New Customer', $password, $password, $version, true))->toBeNull();
    foreach ($counts as $table => $count) {
        expect(DB::table($table)->count())->toBe($count + ($table === 'users' ? 1 : 0));
    }
    expect(json_encode($result, JSON_THROW_ON_ERROR))->not->toContain($email, $password, $secret);
    $customer->delete(); // synthetic retention fixture only
    expect($row->refresh()->registered_user_id)->toBeNull()->and($row->registration_outcome)->toBe('created');
    expect($service->register($org, $review, $row->challenge_id, $secret, 'New Customer', $password, $password, $version, true))->toBeNull();
});

it('requires normal sign in for an existing legacy account and never changes its verification or credentials', function () {
    [$org, , $offer] = guestCommerceFixture('guest-existing-account');
    $version = 'synthetic-consent-v1';
    config(['workspace.commerce_guest_verification' => true, 'workspace.commerce_guest_registration' => true, 'workspace.commerce_guest_account_consent_version' => $version]);
    $existing = User::factory()->unverified()->create(['email' => 'Existing-Account@Example.test']);
    $hash = $existing->password;
    $code = str_replace('_', '-', $offer->code);
    $prepared = app(PreparedDigitalOffers::class)->find($org->id, $code, 'XOF', today()->toDateString());
    expect($prepared)->not->toBeNull();
    $review = (string) Str::uuid();
    $proofService = app(CommerceGuestChallenges::class);
    $proofService->request($org, $review, $code, 'XOF', $prepared->intentFingerprint(), strtolower($existing->email), 'en', '198.51.100.52');
    $row = CommerceGuestChallenge::sole();
    $notice = guestChallengeNotification($row->challenge_id, strtolower($existing->email));
    $proof = $proofService->verify($org, $review, $row->challenge_id, $notice->proofToken(), '198.51.100.52');
    expect($proof)->not->toBeNull();
    $password = 'Synthetic-other-password-2026';
    $result = app(CommerceGuestRegistration::class)->register($org, $review, $row->challenge_id, $proof->sessionSecret(), 'Existing', $password, $password, $version, true);
    expect($result?->outcome)->toBe('sign_in_required')->and($result?->createdUserId)->toBeNull()
        ->and($existing->refresh()->password)->toBe($hash)->and($existing->email_verified_at)->toBeNull()->and($existing->email)->toBe('Existing-Account@Example.test')
        ->and(Auth::guard('web')->check())->toBeFalse()->and($row->refresh()->registration_outcome)->toBe('sign_in_required')->and($row->registered_user_id)->toBeNull()
        ->and($row->email_destination)->toBeNull()->and($row->session_hash)->toBeNull()->and($proofService->currentProof($org, $review, $row->challenge_id, $proof->sessionSecret()))->toBeFalse();
});

it('refuses new user creation if the normalized unique constraint is absent or a database collision occurs', function () {
    [$org, , $offer] = guestCommerceFixture('guest-registration-race');
    $version = 'synthetic-consent-v1';
    config(['workspace.commerce_guest_verification' => true, 'workspace.commerce_guest_registration' => true, 'workspace.commerce_guest_account_consent_version' => $version]);
    $code = str_replace('_', '-', $offer->code);
    $prepared = app(PreparedDigitalOffers::class)->find($org->id, $code, 'XOF', today()->toDateString());
    expect($prepared)->not->toBeNull();
    $review = (string) Str::uuid();
    $email = 'race-guest@example.test';
    $proofService = app(CommerceGuestChallenges::class);
    $proofService->request($org, $review, $code, 'XOF', $prepared->intentFingerprint(), $email, 'en', '198.51.100.53');
    $row = CommerceGuestChallenge::sole();
    $notice = guestChallengeNotification($row->challenge_id, $email);
    $proof = $proofService->verify($org, $review, $row->challenge_id, $notice->proofToken(), '198.51.100.53');
    expect($proof)->not->toBeNull();
    $service = app(CommerceGuestRegistration::class);
    $password = 'Synthetic-guest-password-2026';
    $before = User::count();
    DB::beginTransaction();
    try {
        (require database_path('migrations/2026_12_25_000012_enforce_unique_normalized_user_email.php'))->down();
        expect($service->register($org, $review, $row->challenge_id, $proof->sessionSecret(), 'Race', $password, $password, $version, true))->toBeNull();
        expect(User::count())->toBe($before);
    } finally {
        DB::rollBack();
    }
    User::creating(static function (User $user): void {
        if ($user->email === 'race-guest@example.test') {
            DB::table('users')->insert(['name' => 'Synthetic conflicting identity', 'email' => 'Race-Guest@Example.test', 'password' => Hash::make('synthetic-race-password'), 'created_at' => now(), 'updated_at' => now()]);
        }
    });
    expect($service->register($org, $review, $row->challenge_id, $proof->sessionSecret(), 'Race', $password, $password, $version, true))->toBeNull()
        ->and(User::count())->toBe($before)->and($row->refresh()->registration_outcome)->toBeNull()->and($proofService->currentProof($org, $review, $row->challenge_id, $proof->sessionSecret()))->toBeTrue();
});

it('clears only expired transient guest proof secrets according to retention without deleting history', function () {
    [$org, , $offer] = guestCommerceFixture('guest-retention');
    config(['workspace.commerce_guest_verification' => true, 'workspace.commerce_guest_sensitive_retention_minutes' => 10]);
    $code = str_replace('_', '-', $offer->code);
    $prepared = app(PreparedDigitalOffers::class)->find($org->id, $code, 'XOF', today()->toDateString());
    expect($prepared)->not->toBeNull();
    $service = app(CommerceGuestChallenges::class);
    $first = (string) Str::uuid();
    $second = (string) Str::uuid();
    $service->request($org, $first, $code, 'XOF', $prepared->intentFingerprint(), 'expired-mail@example.test', 'en', '198.51.100.54');
    $service->request($org, $second, $code, 'XOF', $prepared->intentFingerprint(), 'expired-session@example.test', 'en', '198.51.100.55');
    $verified = CommerceGuestChallenge::where('review_id', $second)->sole();
    $notice = guestChallengeNotification($verified->challenge_id, 'expired-session@example.test');
    expect($service->verify($org, $second, $verified->challenge_id, $notice->proofToken(), '198.51.100.55'))->not->toBeNull();
    Carbon::setTestNow(now()->addMinutes(24));
    try {
        expect(Artisan::call('workspace:clear-expired-guest-proof'))->toBe(0)->and(Artisan::output())->toContain('Cleared 0');
    } finally {
        Carbon::setTestNow();
    }
    Carbon::setTestNow(now()->addMinutes(41));
    try {
        expect(Artisan::call('workspace:clear-expired-guest-proof'))->toBe(0)->and(Artisan::output())->toContain('Cleared 2');
        expect(Artisan::output())->not->toContain('expired-mail@example.test', 'expired-session@example.test');
    } finally {
        Carbon::setTestNow();
    }
    expect(CommerceGuestChallenge::count())->toBe(2);
    foreach (CommerceGuestChallenge::all() as $row) {
        expect($row->email_destination)->toBeNull()->and($row->token_hash)->toBeNull()->and($row->session_hash)->toBeNull()->and($row->sensitive_cleared_at)->not->toBeNull();
    }
    $service->request($org, $first, $code, 'XOF', $prepared->intentFingerprint(), 'new-mail@example.test', 'en', '198.51.100.56');
    expect(CommerceGuestChallenge::count())->toBe(3);
    $migration = require base_path('Modules/Portal/database/migrations/2026_12_25_055001_add_guest_credential_redemption.php');
    expect(fn () => $migration->down())->toThrow(RuntimeException::class);
});
