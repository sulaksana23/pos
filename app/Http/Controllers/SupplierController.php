<?php

namespace App\Http\Controllers;

use App\Models\Purchase;
use App\Models\Supplier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SupplierController extends Controller
{
    /**
     * Daftar supplier beserta jumlah pembelian dan sisa hutang.
     */
    public function index(): View
    {
        $suppliers = Supplier::query()
            ->withCount('purchases')
            ->withSum(['purchases as outstanding_total' => fn ($query) => $query->unpaid()], 'total')
            ->withSum(['purchases as outstanding_paid' => fn ($query) => $query->unpaid()], 'paid_amount')
            ->orderBy('name')
            ->get();

        return view('suppliers.index', [
            'suppliers' => $suppliers,
            'totalDebt' => (int) Purchase::query()->unpaid()->selectRaw('COALESCE(SUM(total - paid_amount), 0) as debt')->value('debt'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Supplier::create($this->validated($request) + ['is_active' => $request->boolean('is_active', true)]);

        return redirect()->route('suppliers.index')->with('success', 'Supplier berhasil ditambahkan.');
    }

    public function update(Request $request, Supplier $supplier): RedirectResponse
    {
        $supplier->update($this->validated($request, $supplier) + ['is_active' => $request->boolean('is_active')]);

        return redirect()->route('suppliers.index')->with('success', 'Supplier berhasil diperbarui.');
    }

    /**
     * Hapus supplier (ditolak bila sudah punya riwayat pembelian).
     */
    public function destroy(Supplier $supplier): RedirectResponse
    {
        if ($supplier->purchases()->exists()) {
            return redirect()->route('suppliers.index')
                ->with('error', "Supplier {$supplier->name} sudah punya riwayat pembelian. Nonaktifkan saja.");
        }

        $supplier->delete();

        return redirect()->route('suppliers.index')->with('success', 'Supplier berhasil dihapus.');
    }

    /**
     * @return array{name: string, phone: ?string, address: ?string, note: ?string}
     */
    private function validated(Request $request, ?Supplier $supplier = null): array
    {
        $request->merge(['name' => trim((string) $request->input('name'))]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('suppliers', 'name')->ignore($supplier?->id)],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:255'],
            'note' => ['nullable', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        return [
            'name' => $validated['name'],
            'phone' => filled($validated['phone'] ?? null) ? trim($validated['phone']) : null,
            'address' => filled($validated['address'] ?? null) ? trim($validated['address']) : null,
            'note' => filled($validated['note'] ?? null) ? trim($validated['note']) : null,
        ];
    }
}
