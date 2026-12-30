<?php

namespace App\Http\Controllers;

use App\Http\Requests\Shift\CloseShiftRequest;
use App\Http\Requests\Shift\OpenShiftRequest;
use App\Http\Requests\Shift\StoreMovementRequest;
use App\Models\ActivityLog;
use App\Models\Attendance;
use App\Models\Branch;
use App\Models\CashierShift;
use App\Models\User;
use App\Services\DrawerService;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CashierShiftController extends Controller
{
    /**
     * Admin melihat shift semua kasir; kasir hanya miliknya.
     */
    public function index(Request $request): View
    {
        $user = $request->user();

        return view('shifts.index', [
            'current' => CashierShift::openFor((int) $user->id),
            'shifts' => CashierShift::with('user:id,name')
                ->when(! $user->isAdmin(), fn ($query) => $query->where('user_id', $user->id))
                ->orderByDesc('opened_at')
                ->orderByDesc('id')
                ->paginate(15),
        ]);
    }

    public function store(OpenShiftRequest $request): RedirectResponse
    {
        $userId = (int) $request->user()->id;

        $shift = DB::transaction(function () use ($request, $userId) {
            User::query()->lockForUpdate()->findOrFail($userId);

            if (CashierShift::openFor($userId)) {
                throw ValidationException::withMessages(['opening_cash' => 'Anda masih punya shift yang belum ditutup.']);
            }

            // Ganti shift wajib closing. Baris cabang dikunci agar dua kasir tidak membuka shift bersamaan.
            Branch::query()->lockForUpdate()->findOrFail(Branch::currentId());

            if ($previous = CashierShift::with('user:id,name')->whereNull('closed_at')->first()) {
                throw ValidationException::withMessages(['opening_cash' => "Shift {$previous->user->name} belum ditutup. Ganti shift harus closing dulu: hitung uang laci dan tutup shift itu (atau minta admin menutupnya)."]);
            }

            Attendance::clockIn($userId);

            return CashierShift::create([
                'user_id' => $userId,
                'opened_at' => now(),
                'opening_cash' => (int) $request->validated('opening_cash'),
            ]);
        });

        return redirect()->route('shifts.show', $shift)->with('success', 'Shift dibuka. Selamat bekerja!');
    }

    public function show(Request $request, CashierShift $shift, DrawerService $drawer): View
    {
        $this->authorizeShift($request, $shift);

        return view('shifts.show', [
            'shift' => $shift->load(['user:id,name', 'movements']),
            // Tutup buta: kasir menghitung uang laci tanpa melihat angka sistem sampai shift ditutup.
            'totals' => match (true) {
                $shift->closed_at !== null => $shift->toArray(),
                $request->user()->isAdmin() => $drawer->shiftTotals($shift, now()),
                default => null,
            },
        ]);
    }

    /**
     * Catat uang yang masuk atau keluar laci selama shift berjalan.
     */
    public function storeMovement(StoreMovementRequest $request, CashierShift $shift): RedirectResponse
    {
        $this->authorizeShift($request, $shift);

        DB::transaction(function () use ($request, $shift): void {
            $validated = $request->validated();

            $this->lockOpen($shift)->movements()->create([
                'user_id' => $request->user()->id,
                'direction' => $validated['direction'],
                'amount' => (int) $validated['amount'],
                'note' => trim($validated['note']),
            ]);
        });

        return redirect()->route('shifts.show', $shift)->with('success', 'Uang laci tercatat.');
    }

    public function close(CloseShiftRequest $request, CashierShift $shift, DrawerService $drawer): RedirectResponse
    {
        $this->authorizeShift($request, $shift);

        $difference = DB::transaction(function () use ($request, $shift, $drawer): int {
            $validated = $request->validated();
            $locked = $this->lockOpen($shift);
            $closedAt = now();
            $totals = $drawer->shiftTotals($locked, $closedAt);
            $counted = (int) $validated['counted_cash'];
            $difference = $counted - $totals['expected_cash'];

            $locked->update([
                ...$totals,
                'closed_at' => $closedAt,
                'closed_by' => $request->user()->id,
                'counted_cash' => $counted,
                'difference' => $difference,
                'note' => filled($validated['note'] ?? null) ? trim($validated['note']) : null,
            ]);

            ActivityLog::record('shift.close', "Tutup shift #{$locked->id} (selisih ".Money::rupiah($difference).')', $locked, [
                'expected_cash' => $totals['expected_cash'],
                'counted_cash' => $counted,
                'difference' => $difference,
            ]);

            return $difference;
        });

        $result = match (true) {
            $difference === 0 => 'Uang di laci sesuai.',
            $difference > 0 => 'Uang di laci lebih '.Money::rupiah($difference).'.',
            default => 'Uang di laci kurang '.Money::rupiah(-$difference).'.',
        };

        return redirect()->route('shifts.show', $shift)->with('success', "Shift ditutup. {$result}");
    }

    private function authorizeShift(Request $request, CashierShift $shift): void
    {
        $user = $request->user();

        abort_unless($user->isAdmin() || $shift->user_id === $user->id, 403, 'Shift ini milik kasir lain.');
    }

    private function lockOpen(CashierShift $shift): CashierShift
    {
        $locked = CashierShift::query()->lockForUpdate()->findOrFail($shift->id);

        if ($locked->closed_at) {
            throw ValidationException::withMessages(['shift' => 'Shift ini sudah ditutup.']);
        }

        return $locked;
    }
}
