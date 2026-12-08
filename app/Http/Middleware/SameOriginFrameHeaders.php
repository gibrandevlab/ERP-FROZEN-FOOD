<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Izinkan halaman ERP dimuat di dalam iframe same-origin.
 *
 * X-Frame-Options: SAMEORIGIN hanya mengizinkan framing bila origin
 * pemuat dan halaman ini identik (same-origin), sehingga tetap aman
 * dari clickjacking lintas situs.
 *
 * Middleware ini menggantikan header yang sebelumnya hanya diatur di
 * public/.htaccess, karena `php artisan serve` (Sail) tidak membaca .htaccess.
 */
class SameOriginFrameHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');

        return $response;
    }
}
