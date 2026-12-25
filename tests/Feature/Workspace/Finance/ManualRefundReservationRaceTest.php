<?php

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Services\OrderRefundReservations;
use Tests\Support\Commerce\ManualRefundFixture;
use Tests\TestCase;

final class ManualRefundReservationRaceTest extends TestCase
{
    use DatabaseTruncation, ManualRefundFixture;

    protected function tearDown(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            $this->truncateDatabaseTables();
        }
        parent::tearDown();
    }

    public function test_two_independent_pg_sessions_cannot_reserve_more_than_the_same_verified_source(): void
    {
        [$org, $actor, $reviewer, , , $case, $receipt] = $this->refundFixture('refund-review-race');
        $default = DB::getDefaultConnection();
        $alias = 'refund_reservation_race';
        config(['database.connections.'.$alias => config('database.connections.'.$default)]);
        $other = DB::connection($alias);
        expect(DB::selectOne('SELECT pg_backend_pid() AS pid')->pid)->not->toBe($other->selectOne('SELECT pg_backend_pid() AS pid')->pid);
        $service = app(OrderRefundReservations::class);
        $other->beginTransaction();
        try {
            DB::setDefaultConnection($alias);
            $service->submit($org, $actor, $case->id, $receipt->id, '400', '600', $reviewer->id, (string) Str::uuid());
            DB::setDefaultConnection($default);
            DB::statement("SET lock_timeout = '200ms'");
            try {
                $service->submit($org, $actor, $case->id, $receipt->id, '300', '600', $reviewer->id, (string) Str::uuid());
                $this->fail('Competing session must wait for the same organization lock.');
            } catch (QueryException $e) {
                $this->assertSame('55P03', (string) $e->getCode());
            } finally {
                DB::statement('RESET lock_timeout');
            }
            expect(DB::table('order_refund_reservations')->count())->toBe(0);
            $other->commit();
        } finally {
            DB::setDefaultConnection($default);
            if ($other->transactionLevel() > 0) {
                $other->rollBack();
            }
            DB::purge($alias);
        }
        expect($service->quote($org, $actor, $case->id, $receipt->id)['unreservedAmount'])->toBe('200.0000');
        expect(fn () => $service->submit($org, $actor, $case->id, $receipt->id, '300', '600', $reviewer->id, (string) Str::uuid()))->toThrow(ValidationException::class);
        expect(fn () => $service->submit($org, $actor, $case->id, $receipt->id, '300', '200', $reviewer->id, (string) Str::uuid()))->toThrow(ValidationException::class);
        $service->submit($org, $actor, $case->id, $receipt->id, '200', '200', $reviewer->id, (string) Str::uuid());
        expect($service->quote($org, $actor, $case->id, $receipt->id)['unreservedAmount'])->toBe('0.0000');
        expect(DB::table('order_refund_reservations')->count())->toBe(2);
        expect(DB::table('payments')->count())->toBe(1)->and(DB::table('allocations')->count())->toBe(1)->and(DB::table('journal_entries')->count())->toBe(2);
    }
}
