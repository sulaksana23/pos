<?php

namespace App\Http\Middleware;

use App\Models\Branch;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureServesTables
{
    /**
     * Meja, dapur, reservasi, dan pesanan terbuka hanya ada di restoran atau kafe.
     */
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(Branch::servesTables(), 404, 'Fitur ini hanya untuk restoran atau kafe.');

        return $next($request);
    }
}
