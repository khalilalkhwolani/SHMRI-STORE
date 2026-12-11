<?php

use Illuminate\Support\Facades\Artisan;

Artisan::command('shmri:about', function () {
    $this->info('SHMRI Store — Saudi Arabia / Arabic RTL / Inquiry mode by default.');
})->purpose('Display basic SHMRI project information');
