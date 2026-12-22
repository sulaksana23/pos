<?php

namespace App\Http\Controllers;

use App\Models\DiningTable;
use App\Models\KitchenTicket;
use App\Models\Setting;
use App\Support\QrCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TableController extends Controller
{
    /**
     * Daftar meja beserta status terisi/kosong saat ini dan denah meja.
     */
    public function index(): View
    {
        $tables = DiningTable::query()
            ->withCount('openBills')
            ->with([
                'openBills' => fn ($query) => $query->orderByDesc('updated_at'),
                'reservations' => fn ($query) => $query->onDate(today())->active()->orderBy('reserved_at'),
            ])
            ->orderByRaw('LENGTH(number), number')
            ->get();

        $summary = [
            'total' => $tables->count(),
            'active' => $tables->where('is_active', true)->count(),
            'occupied' => $tables->where('open_bills_count', '>', 0)->count(),
            'reserved' => $tables->filter(
                fn (DiningTable $table) => $table->is_active
                    && $table->open_bills_count === 0
                    && $table->reservations->isNotEmpty()
            )->count(),
            'reservations' => $tables->where('is_active', true)->sum(fn (DiningTable $table) => $table->reservations->count()),
        ];

        return view('tables.index', compact('tables', 'summary'));
    }

    /**
     * Halaman cetak kode QR pesan mandiri pelanggan untuk meja ini.
     */
    public function qr(Request $request, DiningTable $table): View
    {
        $orderUrl = $request->getSchemeAndHttpHost().$table->orderPath();

        return view('tables.qr', [
            'table' => $table,
            'orderUrl' => $orderUrl,
            'qrSvg' => QrCode::svg($orderUrl, 8, 4),
            'storeName' => Setting::storeName(),
            'storeAddress' => (string) Setting::get('store_address', ''),
            'storePhone' => (string) Setting::get('store_phone', ''),
        ]);
    }

    /**
     * Tambah meja baru.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'number' => ['required', 'string', 'max:20', 'unique:dining_tables,number'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:100'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        DiningTable::create([
            'number' => trim($validated['number']),
            'capacity' => $validated['capacity'] ?? null,
            'is_active' => $request->boolean('is_active', true),
        ]);

        return redirect()->route('tables.index')->with('success', 'Meja berhasil ditambahkan.');
    }

    /**
     * Ubah nomor/kapasitas/status meja.
     */
    public function update(Request $request, DiningTable $table): RedirectResponse
    {
        $validated = $request->validate([
            'number' => ['required', 'string', 'max:20', Rule::unique('dining_tables', 'number')->ignore($table->id)],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:100'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $oldNumber = $table->number;
        $newNumber = trim($validated['number']);

        // Nomor meja dipakai sebagai referensi di pesanan terbuka & tiket dapur,
        // jadi ikut diperbarui saat nomor meja diganti.
        if ($newNumber !== $oldNumber) {
            if ($table->openBills()->exists()) {
                return redirect()->route('tables.index')
                    ->with('error', "Meja {$oldNumber} masih punya pesanan terbuka. Pindahkan dulu pesanannya sebelum mengganti nomor meja.");
            }

            if ($table->reservations()->active()->exists()) {
                return redirect()->route('tables.index')
                    ->with('error', "Meja {$oldNumber} masih punya reservasi aktif. Selesaikan atau batalkan reservasinya sebelum mengganti nomor meja.");
            }

            KitchenTicket::where('table_number', $oldNumber)
                ->where('status', '!=', KitchenTicket::STATUS_COMPLETED)
                ->update(['table_number' => $newNumber]);
        }

        $table->update([
            'number' => $newNumber,
            'capacity' => $validated['capacity'] ?? null,
            'is_active' => $request->boolean('is_active'),
        ]);

        return redirect()->route('tables.index')->with('success', 'Meja berhasil diperbarui.');
    }

    /**
     * Hapus meja (ditolak bila masih ada pesanan terbuka di meja tersebut).
     */
    public function destroy(DiningTable $table): RedirectResponse
    {
        if ($table->openBills()->exists()) {
            return redirect()->route('tables.index')
                ->with('error', "Meja {$table->number} masih punya pesanan terbuka. Selesaikan atau pindahkan pesanannya dulu.");
        }

        if ($table->reservations()->active()->exists()) {
            return redirect()->route('tables.index')
                ->with('error', "Meja {$table->number} masih punya reservasi aktif. Batalkan atau pindahkan reservasinya dulu.");
        }

        $table->delete();

        return redirect()->route('tables.index')->with('success', 'Meja berhasil dihapus.');
    }
}
