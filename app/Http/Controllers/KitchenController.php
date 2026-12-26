<?php

namespace App\Http\Controllers;

use App\Events\KitchenTicketsChanged;
use App\Exceptions\ThermalPrinterException;
use App\Http\Requests\Kitchen\UpdateKitchenTicketStatusRequest;
use App\Models\KitchenTicket;
use App\Services\ThermalPrinter;
use App\Support\StoreClock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class KitchenController extends Controller
{
    /**
     * Layar dapur: tiket aktif dalam tiga kolom (Antri / Dimasak / Siap).
     */
    public function index(): View
    {
        $tickets = KitchenTicket::with('items')
            ->active()
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        $columns = [
            KitchenTicket::STATUS_PENDING => $tickets->where('status', KitchenTicket::STATUS_PENDING)->values(),
            KitchenTicket::STATUS_COOKING => $tickets->where('status', KitchenTicket::STATUS_COOKING)->values(),
            KitchenTicket::STATUS_READY => $tickets->where('status', KitchenTicket::STATUS_READY)->values(),
        ];

        $stats = [
            'pending' => $columns[KitchenTicket::STATUS_PENDING]->count(),
            'cooking' => $columns[KitchenTicket::STATUS_COOKING]->count(),
            'ready' => $columns[KitchenTicket::STATUS_READY]->count(),
            'completed_today' => KitchenTicket::where('status', KitchenTicket::STATUS_COMPLETED)
                ->whereBetween('completed_at', StoreClock::range(StoreClock::today()))
                ->count(),
        ];

        return view('kitchen.index', [
            'columns' => $columns,
            'stats' => $stats,
            'signature' => $this->signature($tickets),
        ]);
    }

    /**
     * Ringkasan untuk polling: halaman dapur memuat ulang diri sendiri
     * bila ada tiket yang berubah.
     */
    public function feed(): JsonResponse
    {
        $tickets = KitchenTicket::with('items')->active()->get();

        return response()->json([
            'signature' => $this->signature($tickets),
            'counts' => [
                'pending' => $tickets->where('status', KitchenTicket::STATUS_PENDING)->count(),
                'cooking' => $tickets->where('status', KitchenTicket::STATUS_COOKING)->count(),
                'ready' => $tickets->where('status', KitchenTicket::STATUS_READY)->count(),
            ],
            'tickets' => $tickets->map(fn (KitchenTicket $ticket) => $ticket->toPayload())->values(),
        ]);
    }

    /**
     * Sidik jari isi papan dapur; berubah setiap ada tiket yang ditambah,
     * dipindah status, atau diubah itemnya.
     *
     * @param  Collection<int, KitchenTicket>  $tickets
     */
    private function signature($tickets): string
    {
        return md5($tickets->map(fn (KitchenTicket $ticket) => implode(':', [
            $ticket->id,
            $ticket->status,
            $ticket->updated_at?->format('Y-m-d H:i:s.u'),
            $ticket->items->count(),
            $ticket->orderLabel(),
        ]))->implode('|'));
    }

    /**
     * Ubah status tiket (Antri -> Dimasak -> Siap -> Selesai).
     */
    public function updateStatus(UpdateKitchenTicketStatusRequest $request, KitchenTicket $kitchenTicket): JsonResponse|RedirectResponse
    {
        $validated = $request->validated();

        $target = $validated['status'];

        if (! $kitchenTicket->canTransitionTo($target)) {
            $message = "Status tiket {$kitchenTicket->ticket_no} tidak bisa diubah dari {$kitchenTicket->statusLabel()} ke ".(KitchenTicket::STATUSES[$target] ?? $target).'.';

            if ($request->expectsJson()) {
                return response()->json(['message' => $message], 422);
            }

            return back()->with('error', $message);
        }

        $kitchenTicket->transitionTo($target);

        KitchenTicketsChanged::notify('status', [$kitchenTicket->id], $kitchenTicket->table_number);

        if ($request->expectsJson()) {
            return response()->json(['ticket' => $kitchenTicket->load('items')->toPayload()]);
        }

        return back()->with('success', "Tiket {$kitchenTicket->ticket_no} ditandai {$kitchenTicket->statusLabel()}.");
    }

    /**
     * Tiket dapur siap cetak (80mm).
     */
    public function printTicket(KitchenTicket $kitchenTicket): View
    {
        $kitchenTicket->load('items');

        return view('kitchen.ticket', ['ticket' => $kitchenTicket]);
    }

    /**
     * Cetak tiket dapur langsung ke printer thermal jaringan.
     */
    public function printThermal(Request $request, KitchenTicket $kitchenTicket, ThermalPrinter $printer): JsonResponse|RedirectResponse
    {
        try {
            $printer->printKitchenTicket($kitchenTicket);
        } catch (ThermalPrinterException $e) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], 422);
            }

            return back()->with('error', $e->getMessage());
        }

        if ($request->expectsJson()) {
            return response()->json(['printed' => true]);
        }

        return back()->with('success', 'Tiket dapur berhasil dikirim ke printer.');
    }
}
