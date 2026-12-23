<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

#[Signature('workspace:failed-jobs-count')]
#[Description('Report the aggregate failed-job count without reading job payloads.')]
final class FailedJobsCount extends Command
{
    public function handle(): int
    {
        $database = config('queue.failed.database');
        $table = config('queue.failed.table');
        if (config('queue.failed.driver') !== 'database-uuids' || ! is_string($database) || $database === '' || ! is_string($table) || $table === '') {
            return $this->unavailable();
        }

        try {
            $count = DB::connection($database)->table($table)->count();
        } catch (Throwable) {
            // Error details can contain connection details; this probe reports only availability.
            return $this->unavailable();
        }

        $this->line('Failed jobs: '.$count);

        return self::SUCCESS;
    }

    private function unavailable(): int
    {
        $this->error('Failed-job count unavailable.');

        return self::FAILURE;
    }
}
