<?php

namespace App\Http\Controllers;

use App\Http\Requests\Table\TableRequest;
use App\Models\Branch;
use App\Models\Concerns\BranchScope;
use App\Models\DiningTable;
use App\Models\KitchenTicket;
use App\Models\Setting;
use App\Support\QrCode;
use App\Support\StoreClock;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
                'reservations' => fn ($query) => $query->onDate(StoreClock::today())->active()->orderBy('reserved_at'),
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
    public function qr(Request $request, string $uuid): View
    {
        $table = DiningTable::withoutGlobalScope(BranchScope::class)->where('uuid', $uuid)->firstOrFail();
        Branch::enter((int) $table->branch_id);
        abort_unless(Branch::servesTables(), 404);

        $orderUrl = $request->getSchemeAndHttpHost().$table->orderPath();

        return view('tables.qr', [
            'table' => $table,
            'orderUrl' => $orderUrl,
            'qrSvg' => QrCode::svg($orderUrl, 8, 4),
            'storeName' => Setting::storeName(),
            'storeAddress' => Branch::currentAddress(),
            'storePhone' => Branch::currentPhone(),
        ]);
    }

    /**
     * Tambah meja baru.
     */
    public function store(TableRequest $request): RedirectResponse
    {
        DiningTable::create($request->tableData());

        return redirect()->route('tables.index')->with('success', 'Meja berhasil ditambahkan.');
    }

    /**
     * Ubah nomor/kapasitas/status meja.
     */
    public function update(TableRequest $request, DiningTable $table): RedirectResponse
    {
        $data = $request->tableData();
        $oldNumber = $table->number;
        $newNumber = $data['number'];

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

        $table->update($data);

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
