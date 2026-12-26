<?php

namespace App\Http\Controllers;

use App\Http\Requests\CashClosing\CashClosingFilterRequest;
use App\Http\Requests\CashClosing\StoreCashClosingRequest;
use App\Models\ActivityLog;
use App\Models\CashClosing;
use App\Models\Expense;
use App\Models\PurchasePayment;
use App\Services\DrawerService;
use App\Support\Money;
use App\Support\StoreClock;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CashClosingController extends Controller
{
    public function __construct(private readonly DrawerService $drawer) {}

    /**
     * Halaman tutup kasir: ringkasan tanggal terpilih dan riwayat.
     */
    public function index(CashClosingFilterRequest $request): View
    {
        $validated = $request->validated();

        $date = ! empty($validated['date'])
            ? Carbon::parse($validated['date'])->startOfDay()
            : StoreClock::today();

        if ($date->gt(StoreClock::today())) {
            $date = StoreClock::today();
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
    public function store(StoreCashClosingRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $date = Carbon::parse($validated['date'])->startOfDay();

        if (CashClosing::whereDate('date', $date->toDateString())->exists()) {
            throw ValidationException::withMessages([
                'date' => 'Tanggal ini sudah ditutup. Pilih tanggal lain.',
            ]);
        }

        $summary = $this->summaryForDate($date);
        $expected = (int) $validated['opening_cash'] + $summary['cash_sales'] + $summary['cash_debt_payments'] - $summary['cash_refunds'] - $summary['cash_expenses'];
        $difference = (int) $validated['counted_cash'] - $expected;

        try {
            $closing = CashClosing::create([
                'date' => $date->toDateString(),
                'user_id' => $request->user()->id,
                'opening_cash' => (int) $validated['opening_cash'],
                'cash_sales' => $summary['cash_sales'],
                'cash_debt_payments' => $summary['cash_debt_payments'],
                'cash_refunds' => $summary['cash_refunds'],
                'cash_expenses' => $summary['cash_expenses'],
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

        ActivityLog::record('cash_closing.create', "Tutup kasir {$date->format('d/m/Y')} (selisih {$status})", $closing, [
            'expected_cash' => $expected,
            'counted_cash' => (int) $validated['counted_cash'],
            'difference' => $difference,
        ]);

        return redirect()->route('cash-closings.index', ['date' => $date->toDateString()])
            ->with('success', "Tutup kasir {$date->format('d/m/Y')} disimpan (selisih {$status} ".Money::rupiah(abs($difference)).').');
    }

    /**
     * Hitung ringkasan kas untuk satu tanggal.
     *
     * @return array<string, int>
     */
    private function summaryForDate(Carbon $date): array
    {
        $cashExpenses = (int) Expense::query()
            ->where('payment_method', 'cash')
            ->whereDate('date', $date->toDateString())
            ->sum('amount');

        // Pembayaran ke supplier secara tunai juga mengurangi uang di laci.
        $cashExpenses += (int) PurchasePayment::query()
            ->where('payment_method', 'cash')
            ->whereDate('paid_at', $date->toDateString())
            ->sum('amount');

        [$from, $to] = StoreClock::range($date);

        return $this->drawer->takings($from, $to) + ['cash_expenses' => $cashExpenses];
    }
}
