<?php

namespace App\Http\Middleware;

use App\Models\CashierShift;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CloseShiftFirst
{
    /**
     * Admin yang sedang mengasir menutup shiftnya dulu sebelum membuka dashboard atau halaman pengelolaan.
     * Aksi (POST, PUT, DELETE) tidak ikut tertahan.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($request->isMethod('GET') && $user?->isAdmin() && $shift = CashierShift::openFor((int) $user->id)) {
            return redirect()->route('shifts.show', $shift)
                ->with('error', 'Tutup shift kasir Anda dulu sebelum masuk Dashboard atau menu pengelolaan.');
        }

        return $next($request);
    }
}
