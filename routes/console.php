<?php

use Illuminate\Foundation\DevCommands;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Listen to the named queues in development; production workers are supervised.
DevCommands::artisan('queue:listen --queue=mail,default,exports,imports --tries=3 --timeout=0', 'queue');
