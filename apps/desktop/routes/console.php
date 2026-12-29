<?php

use App\Services\BackgroundRunner;
use Illuminate\Support\Facades\Artisan;

Artisan::command('background:run {job}', function (string $job): void {
    app(BackgroundRunner::class)->run($job);
})->purpose('Run a queued import, export or report');
