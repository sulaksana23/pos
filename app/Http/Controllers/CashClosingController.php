<?php

namespace App\Http\Controllers;

use App\Models\CashClosing;
use App\Models\Transaction;
use App\Models\TransactionReturn;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CashClosingController extends Controller
{
    /**
     * Halaman tutup kasir: ringkasan tanggal terpilih dan riwayat.
     */
    public function index(Request $request): View
    {
        $validated = $request->validate([
            'date' => ['nullable', 'date'],
        ]);

        $date = ! empty($validated['date'])
            ? Carbon::parse($validated['date'])->startOfDay()
            : today();

        if ($date->gt(today())) {
            $date = today();
        }

        $summary = $this->summaryForDate($date);
        $closing = CashClosing::with('user')
            ->whereDate('date', $date->toDateString())
            ->first();

        $history = CashClosing::with('user')
            ->orderByDesc('date')
            ->paginate(12)
            ->withQueryString();

        return view('cash-closings.index', compact('date', 'summary', 'closing', 'history'));
    }

    /**
     * Simpan tutup kasir untuk tanggal tertentu.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'date' => ['required', 'date', 'before_or_equal:today'],
            'opening_cash' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'counted_cash' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $date = Carbon::parse($validated['date'])->startOfDay();

        if (CashClosing::whereDate('date', $date->toDateString())->exists()) {
            throw ValidationException::withMessages([
                'date' => 'Tanggal ini sudah ditutup. Pilih tanggal lain.',
            ]);
        }

        $summary = $this->summaryForDate($date);
        $expected = (int) $validated['opening_cash'] + $summary['cash_sales'] - $summary['cash_refunds'];
        $difference = (int) $validated['counted_cash'] - $expected;

        try {
            CashClosing::create([
                'date' => $date->toDateString(),
                'user_id' => $request->user()->id,
                'opening_cash' => (int) $validated['opening_cash'],
                'cash_sales' => $summary['cash_sales'],
                'cash_refunds' => $summary['cash_refunds'],
                'expected_cash' => $expected,
                'counted_cash' => (int) $validated['counted_cash'],
                'difference' => $difference,
                'note' => filled($validated['note'] ?? null) ? trim($validated['note']) : null,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'date' => 'Tanggal ini sudah ditutup. Pilih tanggal lain.',
            ]);
        }

        $status = $difference === 0 ? 'sesuai' : ($difference > 0 ? 'lebih' : 'kurang');

        return redirect()->route('cash-closings.index', ['date' => $date->toDateString()])
            ->with('success', "Tutup kasir {$date->format('d/m/Y')} disimpan (selisih {$status} Rp ".number_format(abs($difference), 0, ',', '.').').');
    }

    /**
     * Hitung ringkasan kas untuk satu tanggal.
     *
     * @return array<string, int>
     */
    private function summaryForDate(Carbon $date): array
    {
        $completed = Transaction::query()
            ->completed()
            ->whereDate('created_at', $date->toDateString());

        $cashSales = (int) (clone $completed)->where('payment_method', 'cash')->sum('total');
        $nonCashSales = (int) (clone $completed)->where('payment_method', '!=', 'cash')->sum('total');
        $transactionCount = (clone $completed)->count();

        $cashRefunds = (int) TransactionReturn::query()
            ->whereDate('created_at', $date->toDateString())
            ->whereHas('transaction', fn ($query) => $query->where('payment_method', 'cash'))
            ->sum('refund_total');

        return [
            'cash_sales' => $cashSales,
            'non_cash_sales' => $nonCashSales,
            'cash_refunds' => $cashRefunds,
            'transaction_count' => $transactionCount,
        ];
    }
}
