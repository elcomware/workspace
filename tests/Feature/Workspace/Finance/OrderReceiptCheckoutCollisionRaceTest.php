<?php

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Actions\ClaimHostedCheckout;
use Modules\Finance\Services\OrderReceiptReviews;
use Tests\Support\Commerce\HostedCheckoutClaimFixture;
use Tests\TestCase;

/** Two distinct real PostgreSQL sessions; no remote checkout transport. */
final class OrderReceiptCheckoutCollisionRaceTest extends TestCase
{
    use DatabaseTruncation, HostedCheckoutClaimFixture;

    protected function tearDown(): void
    {
        // This test intentionally commits synthetic fixtures across sessions.
        // Clean the test database for neighboring RefreshDatabase cases.
        if (DB::getDriverName() === 'pgsql') {
            $this->truncateDatabaseTables();
        }
        parent::tearDown();
    }

    public function test_claim_and_manual_submission_serialize_in_both_orders_under_distinct_pg_sessions(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Actual checkout/manual race requires independent PostgreSQL sessions.');
        }
        $default = DB::getDefaultConnection();
        $otherName = 'checkout_collision_test_connection';
        config(['database.connections.'.$otherName => config('database.connections.'.$default)]);
        $other = DB::connection($otherName);
        expect(DB::selectOne('SELECT pg_backend_pid() AS pid')->pid)->not->toBe($other->selectOne('SELECT pg_backend_pid() AS pid')->pid);
        [$org, $actor, $order, $reviewer, $buyer, $slot] = $this->fixedFixture('manual-claim-race-claim-first');
        $this->configuredClaim();
        [$bank, $transaction] = $this->matchedReceiptFixture($org, $actor, $order, '600.0000', 'SYNTHETIC-CLAIM-WINS');
        $service = app(OrderReceiptReviews::class);
        $other->beginTransaction();
        try {
            DB::setDefaultConnection($otherName);
            expect(app(ClaimHostedCheckout::class)->handle($org, $buyer, $order->orderId))->not->toBeNull();
            DB::setDefaultConnection($default);
            $this->blocked(fn () => $service->submit($org, $actor, $order->orderId, $bank->id, $transaction->id, $reviewer->id, 'Synthetic payer', 'SYNTHETIC-RACE-REFERENCE'));
            expect(DB::table('order_receipt_reviews')->count())->toBe(0);
            expect($slot->refresh()->state)->toBe('reserved'); // Other session has not committed its claim.
            $other->commit();
        } finally {
            DB::setDefaultConnection($default);
            if ($other->transactionLevel() > 0) {
                $other->rollBack();
            }
        }
        expect($slot->refresh()->state)->toBe('dispatching');
        $hold = $service->submit($org, $actor, $order->orderId, $bank->id, $transaction->id, $reviewer->id, 'Synthetic payer', 'SYNTHETIC-RACE-REFERENCE');
        $details = $service->review($org, $reviewer, $hold->id);
        expect($details['allocationBlocked'])->toBeTrue();
        expect(fn () => $service->decide($org, $reviewer, $hold->id, $details['binding'], 'approved'))->toThrow(ValidationException::class);
        expect($hold->refresh()->status)->toBe('pending')->and(DB::table('payments')->where('organization_id', $org->id)->count())->toBe(0);

        [$org2, $actor2, $order2, $reviewer2, $buyer2, $slot2] = $this->fixedFixture('manual-claim-race-manual-first');
        [$bank2, $transaction2] = $this->matchedReceiptFixture($org2, $actor2, $order2, '600.0000', 'SYNTHETIC-MANUAL-WINS');
        $other->beginTransaction();
        try {
            DB::setDefaultConnection($otherName);
            $hold2 = $service->submit($org2, $actor2, $order2->orderId, $bank2->id, $transaction2->id, $reviewer2->id, 'Synthetic payer', 'SYNTHETIC-RACE-REFERENCE');
            DB::setDefaultConnection($default);
            $this->blocked(fn () => app(ClaimHostedCheckout::class)->handle($org2, $buyer2, $order2->orderId));
            expect(DB::table('hosted_checkout_dispatch_claims')->where('organization_id', $org2->id)->count())->toBe(0);
            $other->commit();
        } finally {
            DB::setDefaultConnection($default);
            if ($other->transactionLevel() > 0) {
                $other->rollBack();
            }
            DB::purge($otherName);
        }
        expect(app(ClaimHostedCheckout::class)->handle($org2, $buyer2, $order2->orderId))->toBeNull();
        $details2 = $service->review($org2, $reviewer2, $hold2->id);
        expect($details2['allocationBlocked'])->toBeFalse();
        $service->decide($org2, $reviewer2, $hold2->id, $details2['binding'], 'approved');
        expect($slot2->refresh()->state)->toBe('reserved');
        expect(DB::table('payments')->where('organization_id', $org2->id)->count())->toBe(1);
    }

    private function blocked(Closure $action): void
    {
        DB::statement("SET lock_timeout = '200ms'");
        try {
            $action();
            $this->fail('The independent checkout/manual session should wait for the same organization lock.');
        } catch (QueryException $exception) {
            $this->assertSame('55P03', (string) $exception->getCode());
        } finally {
            DB::statement('RESET lock_timeout');
        }
    }
}
