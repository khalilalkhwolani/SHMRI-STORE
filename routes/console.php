<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('shmri:about', function () {
    $this->info('SHMRI Store — Saudi Arabia / Arabic RTL / Inquiry mode by default.');
})->purpose('Display basic SHMRI project information');

// Release expired stock reservations for unconfirmed/unpaid orders.
Schedule::command('shmri:expire-reservations')->everyFiveMinutes();
