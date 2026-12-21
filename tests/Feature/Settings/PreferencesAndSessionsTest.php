<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class PreferencesAndSessionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_location_phone_and_bio_persist(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patch(route('profile.update'), [
                'name' => 'Awa Mensah',
                'email' => $user->email,
                'location' => 'Lomé, Togo',
                'phone' => '+228 90 11 22 33',
                'bio' => 'Studio operations lead.',
            ])
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHasNoErrors();

        $fresh = $user->fresh();
        $this->assertSame('Lomé, Togo', $fresh->location);
        $this->assertSame('+228 90 11 22 33', $fresh->phone);
        $this->assertSame('Studio operations lead.', $fresh->bio);
    }

    public function test_account_preferences_persist_across_reloads(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patch(route('appearance.update'), [
                'locale' => 'fr-TG',
                'timezone' => 'Africa/Lome',
                'time_format' => '12',
                'inbox_badge' => 'off',
                'theme' => 'dark',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $fresh = $user->fresh();
        $this->assertSame('fr-TG', $fresh->locale);
        $this->assertSame('Africa/Lome', $fresh->timezone);
        $this->assertSame('12', $fresh->time_format);
        $this->assertSame('off', $fresh->inbox_badge);
        $this->assertSame('dark', $fresh->theme);

        $this->actingAs($user)
            ->get(route('appearance.edit'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('settings/appearance')
                ->where('account.locale', 'fr-TG')
                ->where('account.theme', 'dark')
                ->where('account.inbox_badge', 'off'));
    }

    public function test_sessions_list_and_sign_out_other_sessions(): void
    {
        $user = User::factory()->create();

        DB::table('sessions')->insert([
            'id' => 'other-device-session',
            'user_id' => $user->id,
            'ip_address' => '10.0.0.9',
            'user_agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X) Chrome/120.0',
            'payload' => 'test',
            'last_activity' => now()->subMinutes(5)->getTimestamp(),
        ]);

        $this->actingAs($user)
            ->get(route('sessions.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('settings/sessions')
                ->has('sessions', 1)
                ->where('sessions.0.device', 'Chrome on macOS'));

        $this->actingAs($user)
            ->delete(route('sessions.destroy-others'))
            ->assertRedirect();

        $this->assertFalse(DB::table('sessions')->where('id', 'other-device-session')->exists());
    }
}
