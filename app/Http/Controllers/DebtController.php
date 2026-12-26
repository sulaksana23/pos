<?php

namespace App\Http\Controllers;

use App\Http\Requests\Debt\StoreDebtPaymentRequest;
use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\DebtPayment;
use App\Services\DebtService;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class DebtController extends Controller
{
    /**
     * Pelanggan yang masih punya kasbon, utang terbesar lebih dulu.
     */
    public function index(): View
    {
        $owing = Customer::query()->where('debt', '>', 0);

        return view('debts.index', [
            'totalDebt' => (int) (clone $owing)->sum('debt'),
            'customers' => $owing->orderByDesc('debt')->orderBy('name')->paginate(15),
            'recent' => DebtPayment::query()->with(['customer:id,name', 'user:id,name'])->latest('id')->limit(10)->get(),
        ]);
    }

    /**
     * Catat pembayaran kasbon seorang pelanggan.
     */
    public function store(StoreDebtPaymentRequest $request, Customer $customer, DebtService $debts): RedirectResponse
    {
        $validated = $request->validated();

        $payment = $debts->pay(
            $customer,
            (int) $validated['amount'],
            $validated['method'],
            filled($validated['note'] ?? null) ? trim($validated['note']) : null,
            (int) $request->user()->id,
        );

        ActivityLog::record('debt.payment', "Bayar kasbon {$customer->name} ".Money::rupiah($payment->amount), $customer, [
            'amount' => $payment->amount,
            'debt_after' => $payment->debt_after,
        ]);

        return redirect()->route('customers.show', $customer)->with('success', $payment->debt_after === 0
            ? "Kasbon {$customer->name} sudah lunas."
            : "Pembayaran tercatat. Sisa kasbon {$customer->name}: ".Money::rupiah($payment->debt_after).'.');
    }
}
