<?php

namespace App\Http\Middleware;

use App\Models\Branch;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class UseBranch
{
    /**
     * Kunci session untuk cabang yang dipilih superadmin.
     */
    public const CHOSEN = 'branch_id';

    /**
     * Admin dan kasir bekerja di cabangnya sendiri; superadmin di cabang yang terakhir dipilih.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        Branch::enter($user instanceof User ? $this->branchFor($request, $user) : Branch::MAIN);

        return $next($request);
    }

    private function branchFor(Request $request, User $user): int
    {
        $chosen = $user->isSuperadmin() ? (int) $request->session()->get(self::CHOSEN) : 0;

        return $chosen > 0 && Branch::query()->active()->whereKey($chosen)->exists() ? $chosen : (int) $user->branch_id;
    }
}
