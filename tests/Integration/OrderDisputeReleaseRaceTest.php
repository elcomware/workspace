<?php

namespace Tests\Integration;

use App\Contracts\Finance\OrderAccessHolds;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Finance\Actions\LinkAcceptedOrderInvoice;
use Modules\Finance\Models\OrderDisputeReleaseRequest;
use Modules\Finance\Services\OrderDisputeCases;
use Symfony\Component\Process\Process;
use Tests\Support\Commerce\OrderBillingFixture;
use Tests\TestCase;

final class OrderDisputeReleaseRaceTest extends TestCase
{
    use OrderBillingFixture;

    public function test_two_independent_connections_create_one_request_and_one_approved_release(): void
    {
        $expected = getenv('C5_RELEASE_RACE_DB');
        if ($expected === false) {
            $this->markTestSkipped('Run explicitly against a fresh migrated c5_release_race_* PostgreSQL database.');
        }
        $this->assertTrue(app()->environment('testing') && DB::getDriverName() === 'pgsql');
        $this->assertMatchesRegularExpression('/^c5_release_race_[a-z0-9_]+$/D', $expected);
        $this->assertSame($expected, DB::scalar('select current_database()'));
        $this->assertSame(0, DB::transactionLevel());
        $this->assertFalse(Organization::query()->exists(), 'Fresh disposable database only.');
        [$org, $actor, $order, $invoice, $reviewer] = $this->fixture('synthetic-release-race');
        $this->freezeReviewedFixture($org, $actor, $order, $invoice, $reviewer);
        app(LinkAcceptedOrderInvoice::class)->handle($org, $actor, $order->orderId, $invoice->id);
        $service = app(OrderDisputeCases::class);
        $case = $service->submit($org, $actor, $order->orderId, $reviewer->id, (string) Str::uuid(), 'dispute', 'source_discrepancy');
        $service->decide($org, $reviewer, $case->id, $case->binding, 'continue_hold');
        $common = ['org' => $org->id, 'actor' => $actor->id, 'case' => $case->id, 'reviewer' => $reviewer->id, 'operation' => 'request'];
        $requests = $this->race($org->id, $common + ['uuid' => (string) Str::uuid()], $common + ['uuid' => (string) Str::uuid()]);
        $codes = array_column($requests, 'exit');
        sort($codes);
        $this->assertSame([0, 2], $codes);
        $this->assertSame(1, OrderDisputeReleaseRequest::count());
        $release = OrderDisputeReleaseRequest::sole();
        $authority = app(OrderAccessHolds::class);
        $this->assertSame(1, $authority->active($org->id, $order->orderId)?->activeCount);
        $decision = ['operation' => 'approve', 'org' => $org->id, 'actor' => $reviewer->id, 'release' => $release->id, 'binding' => $release->binding];
        $decisions = $this->race($org->id, $decision, $decision);
        $this->assertSame([0, 0], array_column($decisions, 'exit'));
        $this->assertSame($decisions[0]['result']['id'], $decisions[1]['result']['id']);
        $this->assertSame(1, DB::table('order_dispute_release_decisions')->count());
        $this->assertSame(0, $authority->active($org->id, $order->orderId)?->activeCount);
        $this->assertSame(4, $authority->active($org->id, $order->orderId)?->revision);
        $this->assertSame(1, DB::table('order_dispute_holds')->count());
        $this->assertSame(1, DB::table('order_dispute_decisions')->count());
        $this->assertSame(0, DB::table('payments')->count());
        $this->assertSame(0, DB::table('journal_entries')->count());
    }

    /** @return list<array{exit:int,result:array<string,mixed>}> */
    private function race(int $orgId, array $first, array $second): array
    {
        $workers = [];
        DB::beginTransaction();
        try {
            Organization::whereKey($orgId)->lockForUpdate()->firstOrFail();
            foreach ([$first, $second] as $row) {
                $process = new Process(['php', 'scripts/verify-order-dispute-release-concurrency.php', 'worker', json_encode($row, JSON_THROW_ON_ERROR)], base_path(), timeout: 30);
                $process->start();
                $workers[] = $process;
            }
            $deadline = microtime(true) + 15;
            do {
                DB::statement('SELECT pg_stat_clear_snapshot()');
                $waiting = (int) DB::scalar("SELECT count(*) FROM pg_stat_activity WHERE application_name = 'c5-release-race-worker' AND wait_event_type = 'Lock'");
                if ($waiting >= 2) {
                    break;
                }
                usleep(50000);
            } while (microtime(true) < $deadline);
            $this->assertGreaterThanOrEqual(2, $waiting, 'Both PostgreSQL connections wait on the held organization lock.');
            DB::commit();
            $results = [];
            foreach ($workers as $worker) {
                $exit = $worker->wait();
                $lines = explode(PHP_EOL, trim($worker->getOutput()));
                $results[] = ['exit' => $exit, 'result' => json_decode(end($lines), true, 512, JSON_THROW_ON_ERROR)];
            }

            return $results;
        } finally {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            foreach ($workers as $worker) {
                if ($worker->isRunning()) {
                    $worker->stop();
                }
            }
        }
    }
}
