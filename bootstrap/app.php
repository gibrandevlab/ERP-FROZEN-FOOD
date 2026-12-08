<?php

use App\Http\Middleware\SameOriginFrameHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Header X-Frame-Options: SAMEORIGIN diterapkan di level Laravel agar
        // berlaku juga saat dev server (`php artisan serve` di Sail) yang tidak
        // membaca public/.htaccess. Halaman ERP tetap aman dari clickjacking
        // lintas situs, namun boleh dimuat di iframe same-origin (mis. /pameran).
        $middleware->append(SameOriginFrameHeaders::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
