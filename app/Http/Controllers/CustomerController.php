<?php

namespace App\Http\Controllers;

use App\Http\Requests\Customer\CustomerRequest;
use App\Models\Branch;
use App\Models\Concerns\BranchScope;
use App\Models\Customer;
use App\Models\Transaction;
use App\Models\TransactionReturn;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CustomerController extends Controller
{
    /**
     * Daftar pelanggan dengan pencarian nama / no. HP.
     */
    public function index(Request $request): View
    {
        $customers = Customer::query()
            ->when($request->filled('q'), function ($query) use ($request) {
                $term = '%'.$request->string('q').'%';
                $query->where(fn ($q) => $q->where('name', 'like', $term)->orWhere('phone', 'like', $term));
            })
            ->withCount(['transactions' => fn ($query) => $query->where('status', Transaction::STATUS_COMPLETED)])
            ->withSum(['transactions' => fn ($query) => $query->where('status', Transaction::STATUS_COMPLETED)], 'total')
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return view('customers.index', [
            'customers' => $customers,
            'totalCustomers' => Customer::count(),
        ]);
    }

    /**
     * Cari pelanggan untuk layar kasir (JSON).
     */
    public function search(Request $request): JsonResponse
    {
        $term = trim((string) $request->query('q', ''));

        $customers = Customer::query()
            ->when($term !== '', fn ($query) => $query->where(
                fn ($q) => $q->where('name', 'like', "%{$term}%")->orWhere('phone', 'like', "%{$term}%")
            ))
            ->orderBy('name')
            ->limit(10)
            ->get();

        return response()->json([
            'customers' => $customers->map(fn (Customer $customer) => $customer->toPayload())->values(),
        ]);
    }

    /**
     * Tambah pelanggan (form admin atau tambah cepat dari kasir lewat JSON).
     */
    public function store(CustomerRequest $request): JsonResponse|RedirectResponse
    {
        $customer = Customer::create($request->customerData());

        if ($request->expectsJson()) {
            return response()->json(['customer' => $customer->toPayload()], 201);
        }

        return redirect()->route('customers.show', $customer)->with('success', 'Pelanggan berhasil ditambahkan.');
    }

    /**
     * Detail pelanggan: ringkasan belanja dan riwayat transaksi.
     */
    public function show(Customer $customer): View
    {
        $completed = $customer->transactions()->where('status', Transaction::STATUS_COMPLETED);

        $returns = TransactionReturn::withoutGlobalScope(BranchScope::class)->whereIn('transaction_id', (clone $completed)->select('id'));

        $stats = [
            'count' => (clone $completed)->count(),
            'total' => (int) (clone $completed)->sum('total'),
            'last_at' => (clone $completed)->max('created_at'),
            'points_earned' => (int) (clone $completed)->sum('points_earned') - (int) (clone $returns)->sum('points_deducted'),
            'points_redeemed' => (int) (clone $completed)->sum('points_redeemed') - (int) (clone $returns)->sum('points_restored'),
        ];

        $transactions = $customer->transactions()
            ->where('branch_id', Branch::currentId())
            ->with('user:id,name')
            ->latest()
            ->paginate(15);

        $debtPayments = $customer->debtPayments()->with('user:id,name')->latest('id')->limit(20)->get();

        return view('customers.show', compact('customer', 'stats', 'transactions', 'debtPayments'));
    }

    public function edit(Customer $customer): View
    {
        return view('customers.edit', compact('customer'));
    }

    public function update(CustomerRequest $request, Customer $customer): RedirectResponse
    {
        $customer->update($request->customerData());

        return redirect()->route('customers.show', $customer)->with('success', 'Data pelanggan berhasil diperbarui.');
    }

    /**
     * Hapus pelanggan. Riwayat transaksinya tetap ada tanpa tautan pelanggan.
     */
    public function destroy(Customer $customer): RedirectResponse
    {
        if ($customer->debt > 0) {
            return redirect()->route('customers.show', $customer)
                ->with('error', "{$customer->name} masih punya kasbon ".Money::rupiah($customer->debt).'. Lunasi dulu sebelum dihapus.');
        }

        $customer->delete();

        return redirect()->route('customers.index')->with('success', "Pelanggan {$customer->name} berhasil dihapus.");
    }
}
