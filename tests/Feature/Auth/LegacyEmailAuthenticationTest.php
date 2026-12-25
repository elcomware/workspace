<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Laravel\Fortify\Features;
use Tests\TestCase;

class LegacyEmailAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_legacy_mixed_case_email_can_authenticate_without_rewriting_identity(): void
    {
        $email = 'Legacy-Staff@Example.org';
        $password = 'valid-fixture-password';
        $legacy = User::factory()->create(['email' => $email, 'password' => $password]);
        $hash = $legacy->password;

        foreach ([strtolower($email), strtoupper($email), $email] as $input) {
            $this->post('/login', ['email' => $input, 'password' => $password])->assertRedirect();
            $this->assertAuthenticatedAs($legacy);
            $this->post('/logout')->assertRedirect();
        }
        $this->assertSame($email, $legacy->refresh()->email);
        $this->assertSame($hash, $legacy->password);
    }

    public function test_existing_two_factor_challenge_still_applies_to_legacy_email(): void
    {
        $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());
        $legacy = User::factory()->withTwoFactor()->create(['email' => 'Two-Factor@Example.org']);

        $this->post('/login', ['email' => strtolower($legacy->email), 'password' => 'password'])
            ->assertRedirect(route('two-factor.login'))
            ->assertSessionHas('login.id', $legacy->id);
        $this->assertGuest();
    }

    public function test_legacy_email_reset_uses_stored_recipient_and_token_identity_then_updates_only_password(): void
    {
        Notification::fake();
        $email = 'Legacy-Recovery@Example.org';
        $legacy = User::factory()->create(['email' => $email]);
        $hash = $legacy->password;
        $verified = $legacy->email_verified_at?->toISOString();
        $generic = ['message' => 'If that address can receive a reset link, we will email instructions.'];
        $this->postJson('/forgot-password', ['email' => 'unlisted@example.org'])->assertOk()->assertExactJson($generic);
        $this->postJson('/forgot-password', ['email' => strtolower($email)])->assertOk()->assertExactJson($generic);
        $this->postJson('/forgot-password', ['email' => $email])->assertOk()->assertExactJson($generic);
        $notification = Notification::sent($legacy, ResetPassword::class)->sole();
        $this->assertDatabaseHas('password_reset_tokens', ['email' => $email]);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => strtolower($email)]);
        $this->assertSame($hash, $legacy->refresh()->password);

        $password = 'a-new-fixture-password';
        $this->post('/reset-password', [
            'email' => strtoupper($email), 'token' => $notification->token,
            'password' => $password, 'password_confirmation' => $password,
        ])->assertRedirect('/login')->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check($password, $legacy->refresh()->password));
        $this->assertSame($email, $legacy->email);
        $this->assertSame($verified, $legacy->email_verified_at?->toISOString());
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $email]);

        // Email variants share the existing endpoint's rate-limit bucket.
        foreach ([strtoupper($email), strtolower($email), $email] as $input) {
            $this->postJson('/forgot-password', ['email' => $input])->assertOk()->assertExactJson($generic);
        }
        $this->postJson('/forgot-password', ['email' => strtolower($email)])->assertTooManyRequests();
    }

    public function test_email_case_collisions_fail_closed_for_login_and_both_password_reset_stages(): void
    {
        Notification::fake();
        $email = 'Collided@Example.org';
        $primary = User::factory()->create(['email' => $email, 'password' => 'primary-fixture-password']);
        $this->postJson('/forgot-password', ['email' => strtolower($email)])->assertOk();
        $oldToken = Notification::sent($primary, ResetPassword::class)->sole()->token;
        DB::beginTransaction();
        try {
            // Synthetic legacy state before the normalized uniqueness migration.
            (require database_path('migrations/2026_12_25_000012_enforce_unique_normalized_user_email.php'))->down();
            $other = User::factory()->create(['email' => strtolower($email), 'password' => 'other-fixture-password']);
            $primaryHash = $primary->password;
            $otherHash = $other->password;

            foreach ([[$email, 'primary-fixture-password'], [$other->email, 'other-fixture-password']] as [$input, $password]) {
                $this->post('/login', ['email' => $input, 'password' => $password])->assertSessionHasErrors('email');
                $this->assertGuest();
            }
            Notification::fake();
            $known = ['message' => 'If that address can receive a reset link, we will email instructions.'];
            foreach ([$email, $other->email, 'not-on-file@example.org'] as $input) {
                $this->postJson('/forgot-password', ['email' => $input])->assertOk()->assertExactJson($known);
            }
            Notification::assertNothingSent();
            $this->assertDatabaseMissing('password_reset_tokens', ['email' => $other->email]);

            $this->postJson('/reset-password', [
                'email' => $email, 'token' => $oldToken,
                'password' => 'a-new-fixture-password', 'password_confirmation' => 'a-new-fixture-password',
            ])->assertUnprocessable()->assertJsonPath('errors.email.0', 'The password reset link is invalid or expired.');
            $this->assertSame($primaryHash, $primary->refresh()->password);
            $this->assertSame($otherHash, $other->refresh()->password);
        } finally {
            DB::rollBack();
        }
    }

    public function test_provider_preserves_non_email_and_constrained_email_lookups(): void
    {
        $legacy = User::factory()->create(['name' => 'Legacy', 'email' => 'Legacy-Constraint@Example.org']);
        $other = User::factory()->create(['name' => 'Other']);
        $provider = Auth::createUserProvider('users');
        $input = ['email' => strtolower($legacy->email)];
        $this->assertSame($legacy->id, $provider->retrieveByCredentials(['id' => $legacy->id])?->getAuthIdentifier());
        $this->assertSame($legacy->id, $provider->retrieveByCredentials($input + ['name' => ['Legacy']])?->getAuthIdentifier());
        $this->assertNull($provider->retrieveByCredentials($input + ['name' => 'Other']));
        $this->assertNull($provider->retrieveByCredentials($input + [
            static fn (Builder $query) => $query->where('name', 'unmatched')->orWhere('id', $other->id),
        ]));
        DB::beginTransaction();
        try {
            (require database_path('migrations/2026_12_25_000012_enforce_unique_normalized_user_email.php'))->down();
            User::factory()->create(['name' => 'Duplicate', 'email' => strtolower($legacy->email)]);
            $this->assertNull($provider->retrieveByCredentials($input + ['name' => ['Legacy']]));
        } finally {
            DB::rollBack();
        }
    }
}
