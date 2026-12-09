<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('transactions:expire-unanswered-unlocks')
    ->everyMinute()
    ->withoutOverlapping();

Schedule::command('transactions:expire-unanswered-cancellations')
    ->everyMinute()
    ->withoutOverlapping();

Schedule::command('transactions:send-meetup-reminders')
    ->everyFifteenMinutes()
    ->withoutOverlapping();

Schedule::command('messages:send-unread-reminders')
    ->everyFifteenMinutes()
    ->withoutOverlapping();

Schedule::command('transactions:notify-lapsed-verifications')
    ->everyFifteenMinutes()
    ->withoutOverlapping();
