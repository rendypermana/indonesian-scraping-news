<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Stringable;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('scrape:run --source=auto --limit=30')
    ->everyMinute()
    ->withoutOverlapping()
    ->onSuccess(function (Stringable $output): void {
        $text = trim((string) $output);
        if ($text !== '') {
            fwrite(STDOUT, PHP_EOL.$text.PHP_EOL);
        }
    });
