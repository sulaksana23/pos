<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\Branch;
use App\Models\Concerns\BranchScope;
use App\Support\StoreClock;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class AttendanceController extends Controller
{
    /**
     * Setiap orang melihat absensinya sendiri; admin melihat semua orang di cabang ini beserta rekapnya.
     */
    public function index(Request $request): View
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);
        $user = $request->user();
        $to = isset($validated['to']) ? Carbon::parse($validated['to']) : StoreClock::today();
        $from = (isset($validated['from']) ? Carbon::parse($validated['from']) : $to->copy()->startOfMonth())->min($to);

        $entries = Attendance::query()
            ->with('user:id,name')
            ->when(! $user->isAdmin(), fn ($query) => $query->withoutGlobalScope(BranchScope::class)->where('user_id', $user->id))
            ->whereBetween('clock_in_at', StoreClock::range($from, $to))
            ->orderByDesc('clock_in_at')
            ->get();

        return view('attendances.index', [
            'current' => Attendance::openFor((int) $user->id),
            'entries' => $entries->take(200),
            'summary' => $entries->groupBy('user_id')
                ->map(fn (Collection $rows): array => [
                    'name' => $rows->first()->user->name,
                    'count' => $rows->count(),
                    'minutes' => (int) $rows->sum(fn (Attendance $row): int => $row->minutes()),
                ])
                ->sortBy('name'),
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Attendance::clockIn((int) $request->user()->id);

        return redirect()->route('attendances.index')->with('success', 'Absen masuk tercatat. Selamat bekerja!');
    }

    /**
     * Absen pulang, oleh orangnya sendiri atau admin cabangnya.
     */
    public function update(Request $request, int $attendance): RedirectResponse
    {
        $user = $request->user();
        $entry = Attendance::withoutGlobalScope(BranchScope::class)->findOrFail($attendance);

        abort_unless(
            $entry->user_id === $user->id || ($user->isAdmin() && $entry->branch_id === Branch::currentId()),
            403,
            'Absensi ini milik orang lain.',
        );

        // Yang sudah pulang tidak ditimpa bila tombolnya ditekan dua kali.
        Attendance::withoutGlobalScope(BranchScope::class)
            ->whereKey($entry->id)
            ->whereNull('clock_out_at')
            ->update(['clock_out_at' => now()]);

        return redirect()->route('attendances.index')->with('success', 'Absen pulang tercatat. Terima kasih!');
    }
}
