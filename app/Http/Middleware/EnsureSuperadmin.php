<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureSuperadmin
{
    /**
     * Cabang hanya dibuka dan diatur oleh pemilik toko.
     */
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user()?->isSuperadmin(), 403, 'Hanya superadmin yang boleh membuka dan mengatur cabang.');

        return $next($request);
    }
}
