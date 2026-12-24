<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Transaction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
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
    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $customer = Customer::create($this->validated($request));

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

        $stats = [
            'count' => (clone $completed)->count(),
            'total' => (int) (clone $completed)->sum('total'),
            'last_at' => (clone $completed)->max('created_at'),
            'points_earned' => (int) (clone $completed)->sum('points_earned'),
            'points_redeemed' => (int) (clone $completed)->sum('points_redeemed'),
        ];

        $transactions = $customer->transactions()
            ->with('user:id,name')
            ->latest()
            ->paginate(15);

        return view('customers.show', compact('customer', 'stats', 'transactions'));
    }

    public function edit(Customer $customer): View
    {
        return view('customers.edit', compact('customer'));
    }

    public function update(Request $request, Customer $customer): RedirectResponse
    {
        $customer->update($this->validated($request, $customer));

        return redirect()->route('customers.show', $customer)->with('success', 'Data pelanggan berhasil diperbarui.');
    }

    /**
     * Hapus pelanggan. Riwayat transaksinya tetap ada tanpa tautan pelanggan.
     */
    public function destroy(Customer $customer): RedirectResponse
    {
        $customer->delete();

        return redirect()->route('customers.index')->with('success', "Pelanggan {$customer->name} berhasil dihapus.");
    }

    /**
     * @return array{name: string, phone: ?string, email: ?string, note: ?string}
     */
    private function validated(Request $request, ?Customer $customer = null): array
    {
        $request->merge([
            'phone' => filled($request->input('phone')) ? preg_replace('/[^0-9+]/', '', (string) $request->input('phone')) : null,
        ]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:30', Rule::unique('customers', 'phone')->ignore($customer?->id)],
            'email' => ['nullable', 'email', 'max:255'],
            'note' => ['nullable', 'string', 'max:255'],
        ], [
            'phone.unique' => 'No. HP ini sudah terdaftar untuk pelanggan lain.',
        ]);

        return [
            'name' => trim($validated['name']),
            'phone' => $validated['phone'] ?? null,
            'email' => filled($validated['email'] ?? null) ? trim($validated['email']) : null,
            'note' => filled($validated['note'] ?? null) ? trim($validated['note']) : null,
        ];
    }
}
