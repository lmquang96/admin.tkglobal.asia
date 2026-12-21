<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Carbon\Carbon;

$date = Carbon::now()->format('Ymd');
$preDate = Carbon::now()->subDays(1)->format('Ymd');

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->validateCsrfTokens(except: [
            'upload-order',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })
    ->withSchedule(function ($schedule) use ($date, $preDate) {
        // $schedule->command('app:conversions-scan')->everyTenMinutes();
        // $schedule->command('app:partnerize-scan ' . $preDate . ' ' . $date)->everyTwoHours();
        $schedule->command('app:tiktokshop-scan ' . $preDate)->dailyAt('09:40')->withoutOverlapping();
        $schedule->command('app:click-scan ' . $date)->hourly()->withoutOverlapping();
        $schedule->command('app:click-scan ' . $preDate)->dailyAt('00:05')->withoutOverlapping();
    })->create();
