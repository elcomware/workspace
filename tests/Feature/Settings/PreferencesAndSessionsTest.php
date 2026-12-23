<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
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

    public function test_sessions_list_and_revoke_only_active_own_sessions(): void
    {
        config(['session.driver' => 'database', 'session.lifetime' => 120]);
        $user = User::factory()->create();
        $other = User::factory()->create();
        $now = now()->getTimestamp();
        foreach ([['target-session', $user->id, $now - 300], ['expired-session', $user->id, $now - 7201], ['foreign-session', $other->id, $now - 300], ['second-target', $user->id, $now - 180]] as [$id, $owner, $activity]) {
            DB::table('sessions')->insert(['id' => $id, 'user_id' => $owner, 'ip_address' => '10.0.0.9', 'user_agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X) Chrome/120.0', 'payload' => 'test', 'last_activity' => $activity]);
        }
        $this->actingAs($user)->get(route('sessions.index'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('settings/sessions')->where('sessionManagementAvailable', true)->has('sessions', 2)->where('sessions.0.id', 'second-target')->where('sessions.1.device', 'Chrome on macOS'));
        $current = $this->app['session']->getId();
        $this->withCookie(config('session.cookie'), $current);
        $this->actingAs($user)->delete(route('sessions.destroy', ['sessionId' => $current]))->assertRedirect()->assertSessionHasErrors(['session' => 'Use Sign out to end your current session.']);
        foreach (['expired-session', 'foreign-session', 'missing-session'] as $id) {
            $this->actingAs($user)->delete(route('sessions.destroy', ['sessionId' => $id]))->assertRedirect()->assertSessionHasErrors(['session' => 'This active session is no longer available.']);
        }
        $this->actingAs($user)->delete(route('sessions.destroy', ['sessionId' => 'target-session']))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('sessions', ['id' => 'target-session']);
        $this->actingAs($user)->delete(route('sessions.destroy', ['sessionId' => 'target-session']))->assertRedirect()->assertSessionHasErrors(['session' => 'This active session is no longer available.']);
        $this->actingAs($user)->delete(route('sessions.destroy-others'))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('sessions', ['id' => 'second-target']);
        $this->assertDatabaseHas('sessions', ['id' => 'foreign-session']);
        $this->assertDatabaseHas('sessions', ['id' => $current, 'user_id' => $user->id]);
        $this->actingAs($user)->delete(route('sessions.destroy-others'))->assertRedirect()->assertSessionHasErrors(['session' => 'No other active sessions found.']);
    }

    public function test_non_database_session_management_is_explicitly_unavailable(): void
    {
        config(['session.driver' => 'array']);
        $user = User::factory()->create();
        DB::table('sessions')->insert(['id' => 'stale-sql-row', 'user_id' => $user->id, 'ip_address' => '10.0.0.9', 'user_agent' => 'Synthetic', 'payload' => 'test', 'last_activity' => now()->getTimestamp()]);
        $this->actingAs($user)->get(route('sessions.index'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('sessionManagementAvailable', false)->has('sessions', 0));
        $this->actingAs($user)->delete(route('sessions.destroy', ['sessionId' => 'stale-sql-row']))->assertRedirect()->assertSessionHasErrors(['session' => 'Session management is unavailable. You can still sign out here.']);
        $this->actingAs($user)->delete(route('sessions.destroy-others'))->assertRedirect()->assertSessionHasErrors(['session' => 'Session management is unavailable. You can still sign out here.']);
        $this->assertDatabaseHas('sessions', ['id' => 'stale-sql-row', 'user_id' => $user->id]);
    }

    public function test_session_management_uses_the_configured_table(): void
    {
        Schema::create('qa_sessions', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
        config(['session.driver' => 'database', 'session.table' => 'qa_sessions']);
        $user = User::factory()->create();
        $row = ['id' => 'configured-target', 'user_id' => $user->id, 'ip_address' => '10.0.0.9', 'user_agent' => 'Synthetic', 'payload' => 'test', 'last_activity' => now()->getTimestamp()];
        DB::table('sessions')->insert($row);
        DB::table('qa_sessions')->insert($row);
        $this->actingAs($user)->get(route('sessions.index'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('sessionManagementAvailable', true)->has('sessions', 1)->where('sessions.0.id', 'configured-target'));
        $this->actingAs($user)->delete(route('sessions.destroy', ['sessionId' => 'configured-target']))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('qa_sessions', ['id' => 'configured-target']);
        $this->assertDatabaseHas('sessions', ['id' => 'configured-target']);
    }
}
