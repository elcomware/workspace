<?php

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Services\OrderRefundReservations;
use Modules\Finance\Services\OrderRefundReturns;
use Tests\Support\Commerce\ManualRefundReturnFixture;
use Tests\TestCase;

final class ManualRefundReturnRaceTest extends TestCase
{
    use DatabaseTruncation, ManualRefundReturnFixture;

    protected function tearDown(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            $this->truncateDatabaseTables();
        }
        parent::tearDown();
    }

    public function test_two_real_postgresql_sessions_cannot_claim_one_outgoing_source_twice(): void
    {
        [$org, $actor, $reviewer, $order, , $case, $receipt] = $this->refundFixture('manual-return-race');
        config(['finance-refund-review.return_enabled' => true]);
        $reservations = app(OrderRefundReservations::class);
        $reservation = $reservations->submit($org, $actor, $case->id, $receipt->id, '300', '600', $reviewer->id, (string) Str::uuid());
        $reservations->decide($org, $reviewer, $reservation->id, $reservation->binding, 'approved');
        [$bank, $transaction] = $this->matchedReturn($org, $actor, $order, '300', 'SYNTHETIC-RETURN-RACE');
        $default = DB::getDefaultConnection();
        $alias = 'manual_return_race';
        config(['database.connections.'.$alias => config('database.connections.'.$default)]);
        $other = DB::connection($alias);
        expect(DB::selectOne('SELECT pg_backend_pid() AS pid')->pid)->not->toBe($other->selectOne('SELECT pg_backend_pid() AS pid')->pid);
        $returns = app(OrderRefundReturns::class);
        $other->beginTransaction();
        try {
            DB::setDefaultConnection($alias);
            $first = $returns->submit($org, $actor, $reservation->id, $bank->id, $transaction->id, $reviewer->id, 'Synthetic payee', 'Synthetic return evidence', (string) Str::uuid());
            DB::setDefaultConnection($default);
            DB::statement("SET lock_timeout = '200ms'");
            try {
                $returns->submit($org, $actor, $reservation->id, $bank->id, $transaction->id, $reviewer->id, 'Synthetic payee', 'Synthetic competing evidence', (string) Str::uuid());
                $this->fail('Expected competing session to wait for the organization lock.');
            } catch (QueryException $error) {
                $this->assertSame('55P03', (string) $error->getCode());
            } finally {
                DB::statement('RESET lock_timeout');
            }
            expect(DB::table('order_refund_return_reviews')->count())->toBe(0);
            $other->commit();
        } finally {
            DB::setDefaultConnection($default);
            if ($other->transactionLevel() > 0) {
                $other->rollBack();
            }
            DB::purge($alias);
        }
        expect(fn () => $returns->submit($org, $actor, $reservation->id, $bank->id, $transaction->id, $reviewer->id, 'Synthetic payee', 'Synthetic competing evidence', (string) Str::uuid()))->toThrow(ValidationException::class);
        $returns->decide($org, $reviewer, $first->id, $first->binding, 'approved');
        expect(DB::table('order_refund_return_reviews')->count())->toBe(1)->and(DB::table('order_refund_adjustments')->count())->toBe(1);
        expect(DB::table('payments')->count())->toBe(1)->and(DB::table('allocations')->count())->toBe(1)->and(DB::table('journal_entries')->count())->toBe(3);
    }
}
