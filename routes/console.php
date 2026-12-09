<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Release stock from abandoned checkouts every five minutes
Schedule::command('orders:expire-pending')->everyFiveMinutes()->withoutOverlapping();
