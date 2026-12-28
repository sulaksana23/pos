<?php

namespace App\Http\Controllers;

use App\Http\Requests\Supplier\SupplierRequest;
use App\Models\Branch;
use App\Models\Purchase;
use App\Models\Supplier;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class SupplierController extends Controller
{
    /**
     * Daftar supplier beserta jumlah pembelian dan sisa hutang cabang yang dibuka.
     */
    public function index(): View
    {
        $here = fn ($query) => $query->where('branch_id', Branch::currentId());
        $unpaidHere = fn ($query) => $query->unpaid()->where('branch_id', Branch::currentId());

        $suppliers = Supplier::query()
            ->withCount(['purchases' => $here])
            ->withSum(['purchases as outstanding_total' => $unpaidHere], 'total')
            ->withSum(['purchases as outstanding_returned' => $unpaidHere], 'returned_total')
            ->withSum(['purchases as outstanding_paid' => $unpaidHere], 'paid_amount')
            ->orderBy('name')
            ->get();

        return view('suppliers.index', [
            'suppliers' => $suppliers,
            'totalDebt' => (int) Purchase::query()->unpaid()->selectRaw('COALESCE(SUM(total - returned_total - paid_amount), 0) as debt')->value('debt'),
        ]);
    }

    public function store(SupplierRequest $request): RedirectResponse
    {
        Supplier::create($request->supplierData());

        return redirect()->route('suppliers.index')->with('success', 'Supplier berhasil ditambahkan.');
    }

    public function update(SupplierRequest $request, Supplier $supplier): RedirectResponse
    {
        $supplier->update($request->supplierData());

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
}
