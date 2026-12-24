<?php

namespace App\Observers;

use App\Models\KitchenTicket;
use App\Models\Setting;
use App\Services\ThermalPrinter;
use Throwable;

class KitchenTicketObserver
{
    /**
     * Cetak otomatis tiket dapur baru ke printer thermal bila diaktifkan.
     *
     * Dijalankan setelah respons terkirim: item tiket dibuat sesudah tiket
     * (createMany), dan kegagalan printer tidak boleh menggagalkan penjualan.
     */
    public function created(KitchenTicket $kitchenTicket): void
    {
        if (! Setting::printerEnabled() || ! Setting::printerAutoKitchen()) {
            return;
        }

        $ticketId = $kitchenTicket->id;

        dispatch(function () use ($ticketId): void {
            try {
                $ticket = KitchenTicket::with('items')->find($ticketId);

                if ($ticket && $ticket->items->isNotEmpty()) {
                    app(ThermalPrinter::class)->printKitchenTicket($ticket);
                }
            } catch (Throwable $e) {
                report($e);
            }
        })->afterResponse();
    }
}
