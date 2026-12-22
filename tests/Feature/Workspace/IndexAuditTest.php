<?php

use Illuminate\Support\Facades\DB;

it('does not silently pass the PostgreSQL index audit on a different database engine', function () {
    if (DB::connection()->getDriverName() === 'pgsql') {
        $this->artisan('db:index-audit')->expectsOutput('Missing foreign-key indexes: 0')->assertSuccessful();

        return;
    }
    $this->artisan('db:index-audit')
        ->expectsOutput('The foreign-key index audit requires PostgreSQL.')
        ->assertFailed();
});
