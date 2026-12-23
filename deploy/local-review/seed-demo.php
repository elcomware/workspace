<?php

// Local synthetic fixture only. Never use this as a production installer.
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

if (! $app->environment('local') || config('database.default') !== 'pgsql'
    || config('database.connections.pgsql.host') !== 'postgres'
    || config('database.connections.pgsql.database') !== 'workspace_local_review'
    || config('app.url') !== 'https://localhost:8443') {
    fwrite(STDERR, "Not the dedicated synthetic local review database.\n");
    exit(2);
}

if (Illuminate\Support\Facades\DB::table('users')->exists()) {
    echo "Review database already has users; no demo writes performed.\n";
    exit(0);
}

exit(Illuminate\Support\Facades\Artisan::call('db:seed', ['--no-interaction' => true], new Symfony\Component\Console\Output\ConsoleOutput));
