<?php

use App\Models\User;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Portal\Models\CommerceGuestChallenge;
use Modules\Portal\Notifications\CommerceGuestVerification;
use Tests\Support\Commerce\DigitalOrderFixture;

beforeEach(function () {
    $this->withoutVite();
    Notification::fake();
});

function guestCheckoutConfig(string $slug): void
{
    config(['app.public_site_organization' => $slug,
        'workspace.commerce_order_review' => true,
        'workspace.commerce_guest_verification' => true,
        'workspace.commerce_guest_registration' => true,
        'workspace.commerce_guest_account_consent_version' => 'synthetic-reviewed-v1',
        'workspace.commerce_guest_account_consent_en' => 'Synthetic English account consent for test only.',
        'workspace.commerce_guest_account_consent_fr' => 'Consentement synthétique pour test uniquement.']);
}

it('fails closed unless guest checkout and both reviewed consent texts are configured', function () {
    [$org, , $offer] = DigitalOrderFixture::create('guest-checkout-gate');
    guestCheckoutConfig($org->slug);
    $code = str_replace('_', '-', $offer->code);
    $url = '/portal/commerce/guest/'.$code;
    config(['workspace.commerce_guest_account_consent_fr' => null]);
    $this->get($url)->assertNotFound();
    $this->get('/en/offers/'.$code.'/')->assertOk()->assertInertia(fn (Assert $page) => $page->where('purchaseReviewUrl', '/portal/commerce/review/'.$code));
    config(['workspace.commerce_guest_account_consent_fr' => 'Synthetic approved text']);
    $this->get('/en/offers/'.$code.'/')->assertOk()->assertInertia(fn (Assert $page) => $page->where('purchaseReviewUrl', $url));
    $this->get($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertInertia(fn (Assert $page) => $page->component('portal/commerce-guest')->where('step', 'email')->missing('secret')->missing('digest'));
    $this->get('/fr/offers/'.$code.'/')->assertOk()->assertInertia(fn (Assert $page) => $page->where('purchaseReviewUrl', $url.'?lang=fr'));
    $this->get($url.'?lang=fr')->assertOk()->assertInertia(fn (Assert $page) => $page->where('offerUrl', '/fr/offers/'.$code.'/'));
    expect(CommerceGuestChallenge::count())->toBe(0);
    Notification::assertNothingSent();
});

it('uses explicit mail-code POST and account consent before creating a signed-out customer, without creating an order', function () {
    [$org, , $offer] = DigitalOrderFixture::create('guest-checkout-complete');
    guestCheckoutConfig($org->slug);
    $code = str_replace('_', '-', $offer->code);
    $url = '/portal/commerce/guest/'.$code;
    $email = 'new-checkout@example.test';
    $this->get($url)->assertOk();
    $beforeUsers = User::count();
    $this->postJson($url.'/request', ['email' => $email])->assertOk()->assertExactJson(['step' => 'code']);
    $row = CommerceGuestChallenge::sole();
    $notifiable = (new AnonymousNotifiable)->route('mail', $email);
    $notice = Notification::sent($notifiable, CommerceGuestVerification::class)->sole();
    $token = $row->challenge_id.'.'.$notice->proofToken();
    $this->get($url.'?code='.urlencode($token))->assertRedirect($url);
    $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page->where('step', 'code')->missing('code')->missing('secret'));
    expect($row->refresh()->verified_at)->toBeNull();
    $this->postJson($url.'/verify', ['code' => $token])->assertOk()->assertExactJson(['step' => 'credentials']);
    expect($row->refresh()->verified_at)->not->toBeNull();
    $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page->where('step', 'credentials')->where('consent.version', 'synthetic-reviewed-v1')->missing('secret')->missing('code'));
    $password = 'Synthetic-credential-2026';
    $this->postJson($url.'/register', ['name' => 'Synthetic Buyer', 'password' => $password, 'password_confirmation' => $password, 'accepted' => false])->assertUnprocessable();
    expect(User::count())->toBe($beforeUsers);
    $this->postJson($url.'/register', ['name' => 'Synthetic Buyer', 'password' => 'short', 'password_confirmation' => 'short', 'accepted' => true])->assertUnprocessable();
    expect(session()->get('_old_input'))->toBeNull();
    $this->postJson($url.'/register', ['name' => 'Synthetic Buyer', 'password' => $password, 'password_confirmation' => $password, 'accepted' => true])->assertOk()->assertJsonPath('next', '/login');
    expect(User::count())->toBe($beforeUsers + 1)->and(User::where('email', $email)->sole()->hasVerifiedEmail())->toBeTrue()
        ->and(Auth::guard('web')->check())->toBeFalse()->and(session()->get('commerce.guest_review'))->toBeNull()
        ->and(session()->get('url.intended'))->toContain('/portal/commerce/review/'.$code);
    expect(DB::table('sales_orders')->where('organization_id', $org->id)->count())->toBe(0);
    expect(DB::table('portal_access')->where('organization_id', $org->id)->count())->toBe(0);
    $this->postJson($url.'/register', ['name' => 'Synthetic Buyer', 'password' => $password, 'password_confirmation' => $password, 'accepted' => true])->assertUnprocessable();
});

it('denies stale consent and unbound review and routes existing verified mailbox to normal sign in', function () {
    [$org, , $offer] = DigitalOrderFixture::create('guest-checkout-existing');
    guestCheckoutConfig($org->slug);
    $url = '/portal/commerce/guest/'.str_replace('_', '-', $offer->code);
    $user = User::factory()->unverified()->create(['email' => 'existing-checkout@example.test']);
    $originalHash = $user->password;
    $this->get($url)->assertOk();
    $this->postJson($url.'/request', ['email' => $user->email])->assertOk();
    $row = CommerceGuestChallenge::sole();
    $notice = Notification::sent((new AnonymousNotifiable)->route('mail', $user->email), CommerceGuestVerification::class)->sole();
    $token = $row->challenge_id.'.'.$notice->proofToken();
    $review = session()->get('commerce.guest_review');
    session()->forget('commerce.guest_review');
    $this->postJson($url.'/verify', ['code' => $token])->assertUnprocessable();
    expect($row->refresh()->verified_at)->toBeNull();
    $this->withSession(['commerce.guest_review' => $review])->postJson($url.'/verify', ['code' => $token])->assertOk();
    $changed = 'Changed synthetic English account text';
    config(['workspace.commerce_guest_account_consent_en' => $changed]);
    $password = 'Synthetic-credential-2026';
    $input = ['name' => 'Existing', 'password' => $password, 'password_confirmation' => $password, 'accepted' => true];
    $this->postJson($url.'/register', $input)->assertUnprocessable();
    config(['workspace.commerce_guest_account_consent_en' => 'Synthetic English account consent for test only.']);
    $this->postJson($url.'/register', $input)->assertOk()->assertExactJson(['next' => '/login']);
    expect($user->refresh()->password)->toBe($originalHash)->and($user->email_verified_at)->toBeNull()
        ->and(Auth::guard('web')->check())->toBeFalse()->and($row->refresh()->registration_outcome)->toBe('sign_in_required');
});

it('keeps the step rate limits independent so ordinary review reloads do not block a requested code', function () {
    [$org, , $offer] = DigitalOrderFixture::create('guest-checkout-throttle');
    guestCheckoutConfig($org->slug);
    $url = '/portal/commerce/guest/'.str_replace('_', '-', $offer->code);
    for ($i = 0; $i < 11; $i++) {
        $this->get($url)->assertOk();
    }
    $this->postJson($url.'/request', ['email' => 'throttle@example.test'])->assertOk()->assertExactJson(['step' => 'code']);
    expect(CommerceGuestChallenge::count())->toBe(1);
});
