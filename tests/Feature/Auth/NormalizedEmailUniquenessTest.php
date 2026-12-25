<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

final class NormalizedEmailUniquenessTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_rejects_case_collision_without_rewriting_mixed_case_identity(): void
    {
        $legacy = User::factory()->create(['email' => 'Legacy-Original@Example.org']);
        $hash = $legacy->password;
        expect(fn () => DB::transaction(fn () => User::factory()->create(['email' => 'legacy-original@example.org'])))->toThrow(QueryException::class);
        $this->assertSame('Legacy-Original@Example.org', $legacy->refresh()->email);
        $this->assertSame($hash, $legacy->password);
        $this->assertSame(1, User::query()->whereRaw('lower(email) = ?', ['legacy-original@example.org'])->count());
        User::factory()->create(['email' => 'distinct@example.org']);
    }

    public function test_populated_duplicate_preflight_refuses_migration_and_audit_gives_only_counts(): void
    {
        $migration = require database_path('migrations/2026_12_25_000012_enforce_unique_normalized_user_email.php');
        DB::beginTransaction();
        try {
            $migration->down(); // disposable pre-migration compatibility fixture only
            $first = User::factory()->create(['email' => 'Legacy-Collision@Example.org']);
            $second = User::factory()->create(['email' => 'legacy-collision@example.org']);
            $third = User::factory()->create(['email' => 'Other-Collision@Example.org']);
            $fourth = User::factory()->create(['email' => 'other-collision@example.org']);
            User::factory()->create(['email' => 'unrelated@example.org']);
            $this->assertSame(1, Artisan::call('workspace:audit-normalized-emails'));
            $output = Artisan::output();
            $this->assertStringContainsString('2 duplicate groups, 4 affected users', $output);
            $this->assertStringNotContainsString('collision@example.org', strtolower($output));
            $this->assertStringNotContainsString('unrelated@example.org', strtolower($output));
            expect(fn () => $migration->up())->toThrow(RuntimeException::class, '2 duplicate groups, 4 affected users');
            foreach ([$first, $second, $third, $fourth] as $original) {
                $this->assertSame($original->email, $original->fresh()->email);
                $this->assertSame($original->password, $original->fresh()->password);
            }
        } finally {
            DB::rollBack(); // restores exact constraint and all prior fixture data
        }
        $this->assertSame(0, Artisan::call('workspace:audit-normalized-emails'));
        $this->assertStringContainsString('0 duplicate groups, 0 affected users', Artisan::output());
        User::factory()->create(['email' => 'After-Rollback@Example.org']);
        expect(fn () => DB::transaction(fn () => User::factory()->create(['email' => 'after-rollback@example.org'])))->toThrow(QueryException::class);
    }

    public function test_profile_rejects_another_legacy_mixed_case_email_without_unhandled_database_error(): void
    {
        $legacy = User::factory()->create(['email' => 'Legacy-Profile@Example.org']);
        $user = User::factory()->create();
        $previous = $user->email;
        $this->actingAs($user)->from(route('profile.edit'))->patch(route('profile.update'), ['name' => 'Test User', 'email' => strtolower($legacy->email)])->assertSessionHasErrors('email')->assertRedirect(route('profile.edit'));
        $this->assertSame($previous, $user->fresh()->email);
        $this->assertSame('Legacy-Profile@Example.org', $legacy->fresh()->email);
        $this->actingAs($legacy)->patch(route('profile.update'), ['name' => 'Legacy User', 'email' => strtolower($legacy->email)])->assertSessionHasNoErrors();
        $this->assertSame('legacy-profile@example.org', $legacy->fresh()->email);
    }

    public function test_profile_database_race_returns_generic_email_validation_and_rolls_back(): void
    {
        $user = User::factory()->create();
        $original = $user->email;
        // Deterministic fixture: a conflicting row appears after validation, just before the actual save.
        User::saving(static function (User $saving) use ($user): void {
            if ($saving->id === $user->id && $saving->email === 'race-profile@example.org') {
                DB::table('users')->insert(['name' => 'Synthetic competitor', 'email' => 'Race-Profile@Example.org', 'password' => Hash::make('synthetic-fixture-password'), 'created_at' => now(), 'updated_at' => now()]);
            }
        });
        $this->actingAs($user)->from(route('profile.edit'))->patch(route('profile.update'), ['name' => 'Test User', 'email' => 'race-profile@example.org'])->assertSessionHasErrors('email')->assertRedirect(route('profile.edit'));
        $this->assertSame($original, $user->fresh()->email);
        $this->assertSame(0, User::query()->whereRaw('lower(email) = ?', ['race-profile@example.org'])->count());
    }
}
