<?php

use App\Contracts\Commerce\EligibleDigitalReleases;
use App\Contracts\Sales\AcceptedDigitalOrders;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Modules\Finance\Actions\ClaimHostedCheckout;
use Modules\Finance\Actions\PrepareHostedCheckoutRelease;
use Modules\Finance\Models\HostedCheckoutReleaseReadinessProof;
use Modules\Finance\Services\CheckoutReadinessState;
use Modules\Media\Actions\WithdrawDigitalRelease;
use Modules\Media\Models\Asset;
use Tests\Support\Commerce\HostedCheckoutFileFixture;
use Tests\TestCase;

/** Actual synthetic private release bytes; checkout adapter never sends a request. */
final class HostedCheckoutReleaseReadinessTest extends TestCase
{
    use DatabaseTruncation, HostedCheckoutFileFixture;

    protected function tearDown(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            $this->truncateDatabaseTables();
        }
        parent::tearDown();
    }

    public function test_file_readiness_verifies_actual_bytes_outside_transaction_coalesces_and_then_allows_one_claim(): void
    {
        [$org, $buyer, $order, $reservation] = $this->fileFixture('checkout-file-ready');
        $reader = app(EligibleDigitalReleases::class);
        $this->mock(EligibleDigitalReleases::class, function ($mock) use ($reader): void {
            $mock->shouldReceive('findDatabaseMetadata')->andReturnUsing(fn (int $org, int $release) => $reader->findDatabaseMetadata($org, $release));
            $mock->shouldReceive('verifyStoredBytes')->once()->andReturnUsing(function (int $org, int $release) use ($reader) {
                expect(DB::transactionLevel())->toBe(0);

                return $reader->verifyStoredBytes($org, $release);
            });
            $mock->shouldNotReceive('find');
        });
        $prepare = app(PrepareHostedCheckoutRelease::class);
        expect(app(ClaimHostedCheckout::class)->handle($org, $buyer, $order->orderId))->toBeNull();
        expect(DB::transaction(fn () => $prepare->handle($org, $buyer, $order->orderId)))->toBe(CheckoutReadinessState::Unavailable);
        expect($prepare->handle($org, $buyer, $order->orderId))->toBe(CheckoutReadinessState::Ready);
        expect($prepare->handle($org, $buyer, $order->orderId))->toBe(CheckoutReadinessState::Ready);
        expect(DB::transactionLevel())->toBe(0);
        $proof = DB::table('hosted_checkout_release_readiness')->sole();
        expect($proof->reservation_id)->toBe($reservation->id)->and($proof->order_id)->toBe($order->orderId)->and($proof->order_line_id)->toBe($order->lineId);
        expect(DB::table('hosted_checkout_readiness_leases')->count())->toBe(0);
        $permit = app(ClaimHostedCheckout::class)->handle($org, $buyer, $order->orderId);
        $this->assertNotNull($permit);
        expect(DB::table('hosted_checkout_dispatch_preflights')->where('id', $permit->preflightId)->value('release_readiness_id'))->toBe($proof->id);
        expect(app(ClaimHostedCheckout::class)->handle($org, $buyer, $order->orderId))->toBeNull();
        $this->assertDatabaseCount('payments', 0);
        Http::assertNothingSent();
    }

    public function test_stale_proof_requires_new_verification_and_cannot_be_reused_as_a_buyer_witness(): void
    {
        [$org, $buyer, $order, $reservation] = $this->fileFixture('checkout-file-stale');
        $prepare = app(PrepareHostedCheckoutRelease::class);
        expect($prepare->handle($org, User::factory()->create(), $order->orderId))->toBe(CheckoutReadinessState::Unavailable);
        $this->assertDatabaseCount('hosted_checkout_release_readiness', 0);
        expect($prepare->handle($org, $buyer, $order->orderId))->toBe(CheckoutReadinessState::Ready);
        $old = HostedCheckoutReleaseReadinessProof::query()->sole();
        expect(fn () => $old->forceFill(['revision' => 999])->save())->toThrow(LogicException::class);
        expect(fn () => $old->delete())->toThrow(LogicException::class);
        $rollback = require base_path('Modules/Finance/database/migrations/2026_12_26_000239_create_hosted_checkout_release_readiness.php');
        expect(fn () => $rollback->down())->toThrow(RuntimeException::class);
        $this->travel(301)->seconds();
        expect(app(ClaimHostedCheckout::class)->handle($org, $buyer, $order->orderId))->toBeNull();
        expect($reservation->refresh()->state)->toBe('reserved');
        expect($prepare->handle($org, $buyer, $order->orderId))->toBe(CheckoutReadinessState::Ready);
        $this->assertDatabaseCount('hosted_checkout_release_readiness', 2);
        $latest = HostedCheckoutReleaseReadinessProof::query()->latest('id')->firstOrFail();
        expect($latest->id)->not->toBe($old->id);
        $permit = app(ClaimHostedCheckout::class)->handle($org, $buyer, $order->orderId);
        $this->assertNotNull($permit);
        expect(DB::table('hosted_checkout_dispatch_preflights')->where('id', $permit->preflightId)->value('release_readiness_id'))->toBe($latest->id);
        Http::assertNothingSent();
    }

    public function test_missing_or_same_size_changed_actual_bytes_never_record_readiness(): void
    {
        [$org, $buyer, $order, $reservation] = $this->fileFixture('checkout-file-corruption');
        $accepted = app(AcceptedDigitalOrders::class)->find($org->id, $order->orderId);
        $this->assertNotNull($accepted?->release);
        $asset = Asset::query()->where('organization_id', $org->id)->whereKey($accepted->release->assetId)->firstOrFail();
        $prepare = app(PrepareHostedCheckoutRelease::class);
        $storage = Storage::disk('local');
        $storage->put($asset->object_key, str_repeat('x', $asset->bytes));
        expect(app(EligibleDigitalReleases::class)->findDatabaseMetadata($org->id, $accepted->release->id))->not->toBeNull();
        expect($prepare->handle($org, $buyer, $order->orderId))->toBe(CheckoutReadinessState::Unavailable);
        $storage->delete($asset->object_key);
        expect($prepare->handle($org, $buyer, $order->orderId))->toBe(CheckoutReadinessState::Unavailable);
        expect(app(ClaimHostedCheckout::class)->handle($org, $buyer, $order->orderId))->toBeNull();
        $this->assertDatabaseCount('hosted_checkout_release_readiness', 0);
        $this->assertDatabaseCount('hosted_checkout_readiness_leases', 0);
        expect($reservation->refresh()->state)->toBe('reserved');
        Http::assertNothingSent();
    }

    public function test_committed_lease_coalesces_independent_session_and_withdrawal_after_actual_bytes_denies_proof(): void
    {
        [$org, $buyer, $order, $reservation, $actor] = $this->fileFixture('checkout-file-lease');
        $reader = app(EligibleDigitalReleases::class);
        $default = DB::getDefaultConnection();
        $otherName = 'checkout_file_readiness_test_connection';
        config(['database.connections.'.$otherName => config('database.connections.'.$default)]);
        $other = DB::connection($otherName);
        expect(DB::selectOne('SELECT pg_backend_pid() AS pid')->pid)->not->toBe($other->selectOne('SELECT pg_backend_pid() AS pid')->pid);
        $this->mock(EligibleDigitalReleases::class, function ($mock) use ($reader, $org, $buyer, $order, $actor, $default, $otherName): void {
            $mock->shouldReceive('findDatabaseMetadata')->andReturnUsing(fn (int $org, int $release) => $reader->findDatabaseMetadata($org, $release));
            $mock->shouldReceive('verifyStoredBytes')->once()->andReturnUsing(function (int $orgId, int $release) use ($reader, $org, $buyer, $order, $actor, $default, $otherName) {
                expect(DB::transactionLevel())->toBe(0);
                DB::setDefaultConnection($otherName);
                try {
                    expect(app(PrepareHostedCheckoutRelease::class)->handle($org, $buyer, $order->orderId))->toBe(CheckoutReadinessState::Pending);
                    expect(DB::table('hosted_checkout_readiness_leases')->count())->toBe(1);
                } finally {
                    DB::setDefaultConnection($default);
                }
                $verified = $reader->verifyStoredBytes($orgId, $release);
                $this->assertNotNull($verified);
                app(WithdrawDigitalRelease::class)->handle($org, $actor, $release);

                return $verified;
            });
            $mock->shouldNotReceive('find');
        });
        try {
            expect(app(PrepareHostedCheckoutRelease::class)->handle($org, $buyer, $order->orderId))->toBe(CheckoutReadinessState::Unavailable);
        } finally {
            DB::purge($otherName);
        }
        $this->assertDatabaseCount('hosted_checkout_release_readiness', 0);
        $this->assertDatabaseCount('hosted_checkout_readiness_leases', 0);
        expect($reservation->refresh()->state)->toBe('reserved');
        expect(app(ClaimHostedCheckout::class)->handle($org, $buyer, $order->orderId))->toBeNull();
        Http::assertNothingSent();
    }

    public function test_expired_lease_can_be_recovered_and_superseded_worker_cannot_publish(): void
    {
        [$org, $buyer, $order, $reservation] = $this->fileFixture('checkout-file-expired-lease');
        $key = ['organization_id' => $org->id, 'reservation_id' => $reservation->id];
        DB::table('hosted_checkout_readiness_leases')->insert($key + ['lease_digest' => hash('sha256', 'synthetic-expired-lease'), 'expires_at' => now()->subSecond()]);
        $reader = app(EligibleDigitalReleases::class);
        $replacement = hash('sha256', 'synthetic-successor-lease');
        $this->mock(EligibleDigitalReleases::class, function ($mock) use ($reader, $org, $key, $replacement): void {
            $mock->shouldReceive('findDatabaseMetadata')->andReturnUsing(fn (int $org, int $release) => $reader->findDatabaseMetadata($org, $release));
            $mock->shouldReceive('verifyStoredBytes')->once()->andReturnUsing(function (int $orgId, int $release) use ($reader, $org, $key, $replacement) {
                $verified = $reader->verifyStoredBytes($orgId, $release);
                $this->assertNotNull($verified);
                $this->travel(901)->seconds();
                // Synthetic exact replacement of a crashed/expired worker under the same organization lock.
                DB::transaction(function () use ($org, $key, $replacement): void {
                    Organization::query()->whereKey($org->id)->lockForUpdate()->firstOrFail();
                    DB::table('hosted_checkout_readiness_leases')->where($key)->update(['lease_digest' => $replacement, 'expires_at' => now()->addSeconds(900)]);
                });

                return $verified;
            });
        });
        expect(app(PrepareHostedCheckoutRelease::class)->handle($org, $buyer, $order->orderId))->toBe(CheckoutReadinessState::Unavailable);
        $this->assertDatabaseCount('hosted_checkout_release_readiness', 0);
        expect(DB::table('hosted_checkout_readiness_leases')->where($key)->value('lease_digest'))->toBe($replacement);
        $this->travel(901)->seconds();
        app()->instance(EligibleDigitalReleases::class, $reader);
        expect(app(PrepareHostedCheckoutRelease::class)->handle($org, $buyer, $order->orderId))->toBe(CheckoutReadinessState::Ready);
        expect(DB::table('hosted_checkout_readiness_leases')->where($key)->exists())->toBeFalse();
        $this->assertDatabaseCount('hosted_checkout_release_readiness', 1);
        Http::assertNothingSent();
    }
}
