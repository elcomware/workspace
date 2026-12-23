<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

it('reports only the aggregate failed-job count', function () {
    $this->artisan('workspace:failed-jobs-count')
        ->expectsOutput('Failed jobs: 0')
        ->assertSuccessful();

    DB::table('failed_jobs')->insert([
        'uuid' => (string) Str::uuid(),
        'connection' => 'synthetic',
        'queue' => 'synthetic',
        'payload' => '{}',
        'exception' => 'synthetic fixture detail',
        'failed_at' => now(),
    ]);

    $this->artisan('workspace:failed-jobs-count')
        ->expectsOutput('Failed jobs: 1')
        ->doesntExpectOutput('synthetic fixture detail')
        ->assertSuccessful();

    expect(DB::table('failed_jobs')->count())->toBe(1);
});

it('does not report zero when failed-job storage is unavailable', function () {
    config(['queue.failed.driver' => 'null']);
    $this->artisan('workspace:failed-jobs-count')
        ->expectsOutput('Failed-job count unavailable.')
        ->assertFailed();
});
