<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\BalanceEntry;
use App\Models\Branch;
use App\Services\BalanceSheetService;
use App\Support\Money;
use App\Support\StoreClock;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class BalanceSheetController extends Controller
{
    public function index(BalanceSheetService $sheet): View
    {
        return view('reports.balance-sheet', [
            'sheet' => $sheet->build(),
            'entries' => BalanceEntry::query()->latest('date')->latest('id')->get(),
            'manyBranches' => Branch::query()->active()->count() > 1,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(BalanceEntry::KINDS))],
            'name' => ['required', 'string', 'max:100'],
            // Boleh negatif untuk mengurangi, misalnya cicilan pinjaman atau penyusutan alat.
            'amount' => ['required', 'integer', 'not_in:0', 'between:-1000000000000,1000000000000'],
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.StoreClock::today()->toDateString()],
        ]);

        $entry = BalanceEntry::create([...$data, 'user_id' => $request->user()->id]);
        ActivityLog::record('balance.create', "Isian neraca {$entry->name} ".Money::rupiah($entry->amount), $entry);

        return redirect()->route('reports.balance-sheet')->with('success', 'Isian neraca disimpan.');
    }

    public function destroy(BalanceEntry $entry): RedirectResponse
    {
        ActivityLog::record('balance.delete', "Hapus isian neraca {$entry->name} ".Money::rupiah($entry->amount));
        $entry->delete();

        return redirect()->route('reports.balance-sheet')->with('success', 'Isian neraca dihapus.');
    }
}
