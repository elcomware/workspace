<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PrivatePasswordRecoveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_link_requests_have_the_same_outward_response_for_known_absent_and_throttled_mailboxes(): void
    {
        Notification::fake();
        $recipient = User::factory()->create();
        $generic = 'If that address can receive a reset link, we will email instructions.';
        $this->postJson('/forgot-password', ['email' => 'absent-recovery@example.org'])
            ->assertOk()->assertExactJson(['message' => $generic]);
        $this->postJson('/forgot-password', ['email' => $recipient->email])
            ->assertOk()->assertExactJson(['message' => $generic]);
        $this->postJson('/forgot-password', ['email' => $recipient->email])
            ->assertOk()->assertExactJson(['message' => $generic]);
        $this->from('/forgot-password')->post('/forgot-password', ['email' => 'absent-recovery@example.org'])
            ->assertRedirect('/forgot-password')->assertSessionHas('status', $generic)->assertSessionHasNoErrors();
        Notification::assertSentToTimes($recipient, ResetPassword::class, 1);
        Notification::assertCount(1);
    }

    public function test_bad_reset_tokens_reveal_no_account_state_and_do_not_change_passwords(): void
    {
        Notification::fake();
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $before = $other->password;
        $this->post('/forgot-password', ['email' => $owner->email])->assertRedirect();
        $token = Notification::sent($owner, ResetPassword::class)->sole()->token;
        $newPassword = 'a-test-only-new-password';
        $body = ['token' => $token, 'password' => $newPassword, 'password_confirmation' => $newPassword];
        foreach ([$other->email, 'unknown-reset@example.org'] as $email) {
            $this->postJson('/reset-password', ['email' => $email] + $body)
                ->assertUnprocessable()->assertJsonPath('errors.email.0', 'The password reset link is invalid or expired.');
        }

        $this->assertSame($before, $other->refresh()->password);
        $this->post('/reset-password', ['email' => $owner->email] + $body)->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check($newPassword, $owner->refresh()->password));
        $this->post('/reset-password', ['email' => $owner->email] + $body)
            ->assertSessionHasErrors(['email' => 'The password reset link is invalid or expired.']);
    }

    public function test_public_password_recovery_attempts_are_rate_limited_independent_of_account_existence(): void
    {
        Notification::fake();
        foreach (range(1, 5) as $attempt) {
            $this->postJson('/forgot-password', ['email' => 'absent-recovery@example.org'])->assertOk();
        }
        $this->postJson('/forgot-password', ['email' => 'ABSENT-RECOVERY@example.org'])->assertTooManyRequests();
        Notification::assertNothingSent();
    }
}
