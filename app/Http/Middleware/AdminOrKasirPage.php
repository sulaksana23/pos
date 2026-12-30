<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AdminOrKasirPage
{
    /**
     * Kasir hanya berjualan: halaman pengelolaan toko mengarahkannya ke layar kasir.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->isAdmin()) {
            // Pesan dari halaman sebelumnya, mis. setelah masuk, tetap tampil di kasir.
            $request->session()->reflash();

            return redirect()->route('kasir');
        }

        return $next($request);
    }
}
