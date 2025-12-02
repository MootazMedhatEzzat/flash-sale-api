<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

// 1. Standard Inspire Command
Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// 2. Schedule the Hold Expiration Logic
Schedule::command('holds:expire')
    ->everyMinute()
    ->withoutOverlapping();