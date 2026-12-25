<?php

namespace Modules\Finance\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\Finance\Actions\RecheckHostedCheckout;
use Modules\Finance\Jobs\ConfirmHostedCheckoutJob;

final class RecheckHostedCheckouts extends Command
{
    protected $signature = 'finance:recheck-hosted-checkouts {--limit=20 : Maximum sessions to queue (1–50)}';

    protected $description = 'Queue bounded due reads of already recorded hosted checkout sessions';

    public function handle(): int
    {
        if (! RecheckHostedCheckout::enabled(true)) {
            return self::SUCCESS;
        }
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 50]]);
        if ($limit === false) {
            return self::INVALID;
        }
        $rows = DB::table('hosted_checkout_sessions as s')
            ->join('hosted_checkout_reservations as r', function ($join): void {
                $join->on('r.organization_id', '=', 's.organization_id')->on('r.id', '=', 's.reservation_id');
            })
            ->leftJoin('hosted_checkout_rechecks as k', function ($join): void {
                $join->on('k.organization_id', '=', 's.organization_id')->on('k.session_id', '=', 's.id');
            })
            ->leftJoin('hosted_checkout_capture_observations as o', function ($join): void {
                $join->on('o.organization_id', '=', 's.organization_id')->on('o.session_id', '=', 's.id');
            })
            ->where('r.mode', 'sandbox')->whereIn('r.state', ['session_ready', 'uncertain'])->whereNull('o.id')
            ->where(function ($query): void {
                $query->whereNull('k.id')->orWhere(fn ($due) => $due->where('k.attempts', '<', RecheckHostedCheckout::MAX_AUTOMATIC_CHECKS)->where('k.next_check_at', '<=', now()));
            })->orderBy('s.id')->limit($limit)->get(['s.organization_id', 's.reservation_id']);
        foreach ($rows as $row) {
            ConfirmHostedCheckoutJob::dispatch((int) $row->organization_id, (int) $row->reservation_id, true);
        }
        $this->line('Queued '.$rows->count().' due hosted checkout reads.');

        return self::SUCCESS;
    }
}
