<?php

namespace App\Http\Controllers;

use App\Http\Requests\Reservation\ReservationFilterRequest;
use App\Http\Requests\Reservation\ReservationRequest;
use App\Models\DiningTable;
use App\Models\TableReservation;
use App\Support\StoreClock;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ReservationController extends Controller
{
    /**
     * Daftar reservasi meja untuk satu tanggal (default hari ini).
     */
    public function index(ReservationFilterRequest $request): View
    {
        $validated = $request->validated();

        $date = isset($validated['date'])
            ? Carbon::createFromFormat('Y-m-d', $validated['date'])->startOfDay()
            : StoreClock::today();

        $status = $validated['status'] ?? null;

        $dayReservations = TableReservation::query()
            ->whereDate('reserved_at', $date->toDateString())
            ->get();

        $reservations = TableReservation::query()
            ->onDate($date)
            ->when($status, fn ($query) => $query->where('status', $status))
            ->orderBy('reserved_at')
            ->orderBy('id')
            ->get();

        $summary = [
            'total' => $dayReservations->count(),
            'booked' => $dayReservations->where('status', TableReservation::STATUS_BOOKED)->count(),
            'seated' => $dayReservations->where('status', TableReservation::STATUS_SEATED)->count(),
            'done' => $dayReservations->where('status', TableReservation::STATUS_DONE)->count(),
            'cancelled' => $dayReservations->where('status', TableReservation::STATUS_CANCELLED)->count(),
            'guests' => $dayReservations
                ->whereNotIn('status', [TableReservation::STATUS_CANCELLED])
                ->sum('party_size'),
        ];

        $tables = DiningTable::query()
            ->active()
            ->orderByRaw('LENGTH(number), number')
            ->get(['id', 'number', 'capacity']);

        return view('reservations.index', [
            'date' => $date,
            'status' => $status,
            'statuses' => TableReservation::STATUSES,
            'reservations' => $reservations,
            'summary' => $summary,
            'tables' => $tables,
        ]);
    }

    /**
     * Catat reservasi meja baru.
     */
    public function store(ReservationRequest $request): RedirectResponse
    {
        $data = $this->reservationData($request);

        TableReservation::create($data + [
            'status' => TableReservation::STATUS_BOOKED,
            'user_id' => $request->user()->id,
        ]);

        return redirect()
            ->route('reservations.index', ['date' => $data['reserved_at']->toDateString()])
            ->with('success', "Reservasi {$data['customer_name']} untuk Meja {$data['table_number']} dicatat.");
    }

    /**
     * Ubah reservasi yang masih berstatus Dipesan.
     */
    public function update(ReservationRequest $request, TableReservation $reservation): RedirectResponse
    {
        if ($reservation->status !== TableReservation::STATUS_BOOKED) {
            return redirect()
                ->route('reservations.index', ['date' => $reservation->reserved_at->toDateString()])
                ->with('error', 'Hanya reservasi berstatus Dipesan yang bisa diubah.');
        }

        $data = $this->reservationData($request, $reservation->id);

        $reservation->update($data);

        return redirect()
            ->route('reservations.index', ['date' => $data['reserved_at']->toDateString()])
            ->with('success', 'Reservasi berhasil diperbarui.');
    }

    /**
     * Dudukkan tamu reservasi: lanjut ke layar kasir dengan meja & nama terisi.
     */
    public function seat(TableReservation $reservation): RedirectResponse
    {
        $date = $reservation->reserved_at->toDateString();

        if ($reservation->status !== TableReservation::STATUS_BOOKED) {
            return redirect()->route('reservations.index', ['date' => $date])
                ->with('error', 'Reservasi ini tidak bisa didudukkan.');
        }

        $table = $reservation->table;

        if (! $table || ! $table->is_active) {
            return redirect()->route('reservations.index', ['date' => $date])
                ->with('error', "Meja {$reservation->table_number} sudah tidak aktif. Pindahkan reservasi ke meja lain dulu.");
        }

        $reservation->update([
            'status' => TableReservation::STATUS_SEATED,
            'seated_at' => now(),
        ]);

        return redirect()
            ->route('kasir', ['table' => $reservation->table_number, 'customer' => $reservation->customer_name])
            ->with('success', "Reservasi {$reservation->customer_name} didudukkan di Meja {$reservation->table_number}. Buat pesanannya di layar kasir.");
    }

    /**
     * Tandai reservasi yang sudah duduk sebagai selesai.
     */
    public function complete(TableReservation $reservation): RedirectResponse
    {
        $date = $reservation->reserved_at->toDateString();

        if ($reservation->status !== TableReservation::STATUS_SEATED) {
            return redirect()->route('reservations.index', ['date' => $date])
                ->with('error', 'Hanya reservasi yang sudah duduk yang bisa diselesaikan.');
        }

        $reservation->update(['status' => TableReservation::STATUS_DONE]);

        return redirect()->route('reservations.index', ['date' => $date])
            ->with('success', 'Reservasi selesai.');
    }

    /**
     * Batalkan reservasi yang belum didudukkan.
     */
    public function cancel(TableReservation $reservation): RedirectResponse
    {
        $date = $reservation->reserved_at->toDateString();

        if ($reservation->status !== TableReservation::STATUS_BOOKED) {
            return redirect()->route('reservations.index', ['date' => $date])
                ->with('error', 'Hanya reservasi berstatus Dipesan yang bisa dibatalkan.');
        }

        $reservation->update(['status' => TableReservation::STATUS_CANCELLED]);

        return redirect()->route('reservations.index', ['date' => $date])
            ->with('success', 'Reservasi dibatalkan.');
    }

    /**
     * Data reservasi siap simpan; cek meja aktif & bentrok jadwal tetap di sini karena bergantung pada data saat ini.
     *
     * @return array<string, mixed>
     */
    private function reservationData(ReservationRequest $request, ?int $ignoreId = null): array
    {
        $validated = $request->validated();

        $table = DiningTable::query()->whereKey($validated['dining_table_id'])->where('is_active', true)->first();

        if (! $table) {
            throw ValidationException::withMessages([
                'dining_table_id' => 'Meja yang dipilih tidak ditemukan atau sudah tidak aktif.',
            ]);
        }

        $reservedAt = Carbon::createFromFormat(
            'Y-m-d H:i',
            $validated['reserved_date'].' '.$validated['reserved_time']
        );

        if (TableReservation::hasConflict($table->id, $reservedAt, $ignoreId)) {
            throw ValidationException::withMessages([
                'reserved_time' => "Meja {$table->number} sudah punya reservasi aktif dalam ".TableReservation::SLOT_MINUTES.' menit di sekitar jam tersebut.',
            ]);
        }

        return [
            'dining_table_id' => $table->id,
            'table_number' => $table->number,
            'customer_name' => trim($validated['customer_name']),
            'customer_phone' => filled($validated['customer_phone'] ?? null) ? trim((string) $validated['customer_phone']) : null,
            'party_size' => (int) $validated['party_size'],
            'reserved_at' => $reservedAt,
            'note' => filled($validated['note'] ?? null) ? trim((string) $validated['note']) : null,
        ];
    }
}
