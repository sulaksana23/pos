<?php

namespace App\Events;

use App\Models\DiningTable;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Papan dapur berubah (tiket dibuat, diubah, dihapus, atau pindah status).
 * Disiarkan langsung (tanpa queue) setelah transaksi DB selesai; kegagalan
 * siaran dilaporkan tanpa menggagalkan request.
 */
class KitchenTicketsChanged implements ShouldBroadcastNow, ShouldDispatchAfterCommit, ShouldRescue
{
    use Dispatchable, InteractsWithSockets;

    /**
     * @param  array<int, int>  $ticketIds
     */
    public function __construct(
        public string $action,
        public array $ticketIds = [],
    ) {}

    /**
     * Beri tahu layar dapur dan (bila ada) halaman pesan mandiri meja terkait.
     *
     * @param  array<int, int>  $ticketIds
     */
    public static function notify(string $action, array $ticketIds = [], ?string $tableNumber = null): void
    {
        rescue(function () use ($action, $ticketIds, $tableNumber): void {
            event(new self($action, array_values(array_filter($ticketIds))));

            if (filled($tableNumber)) {
                $token = DiningTable::where('number', $tableNumber)->value('public_token');

                if ($token) {
                    event(new SelfOrderStatusChanged($token));
                }
            }
        });
    }

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('kitchen')];
    }

    public function broadcastAs(): string
    {
        return 'kitchen.changed';
    }

    /**
     * @return array{action: string, ticket_ids: array<int, int>}
     */
    public function broadcastWith(): array
    {
        return ['action' => $this->action, 'ticket_ids' => $this->ticketIds];
    }
}
