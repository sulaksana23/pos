<?php

namespace App\Services;

use App\Events\KitchenTicketsChanged;
use App\Models\KitchenTicket;
use App\Models\KitchenTicketItem;
use App\Models\OpenBill;
use App\Models\Transaction;
use App\Support\RetryOnDuplicate;
use Illuminate\Support\Collection;

class KitchenTicketService
{
    /**
     * Buat atau perbarui tiket dapur untuk sebuah pesanan terbuka.
     * Bila item pesanan berubah, tiket dikembalikan ke antrian (pending).
     */
    public function syncForOpenBill(OpenBill $bill): ?KitchenTicket
    {
        $bill->loadMissing('items');

        if ($bill->items->isEmpty() || $bill->skip_kitchen_ticket) {
            return null;
        }

        $rows = $this->rowsFromOpenBill($bill);

        $existing = KitchenTicket::with('items')
            ->where('open_bill_id', $bill->id)
            ->where('status', '!=', KitchenTicket::STATUS_COMPLETED)
            ->latest('id')
            ->first();

        if (! $existing) {
            return $this->create([
                'open_bill_id' => $bill->id,
                'order_type' => $bill->order_type,
                'table_number' => $bill->table_number,
                'customer_name' => $bill->customer_name,
                'note' => $bill->note,
                'user_id' => $bill->user_id,
            ], $rows);
        }

        $existingRows = $existing->items->map(fn ($item) => [
            'product_id' => $item->product_id,
            'product_name' => $item->product_name,
            'product_category' => $item->product_category,
            'qty' => (int) $item->qty,
            'note' => $item->note,
            'modifiers' => $item->modifiers,
        ])->all();

        $identity = fn (array $rows) => collect($rows)
            ->map(fn ($row) => $row['product_id'].'|'.$row['product_name'].'|'.$row['qty'].'|'.($row['note'] ?? '').'|'.json_encode($row['modifiers'] ?? null))
            ->sort()
            ->values()
            ->implode(',');

        $headerChanged = $existing->order_type !== $bill->order_type
            || $existing->table_number !== $bill->table_number
            || $existing->customer_name !== $bill->customer_name
            || $existing->note !== $bill->note;

        if ($identity($existingRows) === $identity($rows)) {
            if ($headerChanged) {
                $existing->update([
                    'order_type' => $bill->order_type,
                    'table_number' => $bill->table_number,
                    'customer_name' => $bill->customer_name,
                    'note' => $bill->note,
                ]);

                KitchenTicketsChanged::notify('updated', [$existing->id], $bill->table_number);
            }

            return $existing;
        }

        $existing->items()->delete();
        $existing->items()->createMany($rows);
        $existing->update([
            'order_type' => $bill->order_type,
            'table_number' => $bill->table_number,
            'customer_name' => $bill->customer_name,
            'note' => $bill->note,
            'status' => KitchenTicket::STATUS_PENDING,
            'started_at' => null,
            'ready_at' => null,
        ]);

        KitchenTicketsChanged::notify('updated', [$existing->id], $bill->table_number);

        return $existing->load('items');
    }

    /**
     * Buat tiket dapur dari transaksi penjualan yang sudah tersimpan.
     */
    public function createForTransaction(Transaction $transaction, ?OpenBill $bill = null): ?KitchenTicket
    {
        $transaction->loadMissing('items');

        if ($transaction->items->isEmpty()) {
            return null;
        }

        $rows = $transaction->items->map(fn ($item) => [
            'product_id' => $item->product_id,
            'product_name' => $item->product_name,
            'product_category' => $item->product_category,
            'qty' => (int) $item->qty,
            'note' => $item->note,
            'modifiers' => $item->modifiers,
        ])->all();

        return $this->create([
            'transaction_id' => $transaction->id,
            'open_bill_id' => null,
            'order_type' => $transaction->order_type ?: ($bill->order_type ?? 'dine_in'),
            'table_number' => $transaction->table_number ?? $bill?->table_number,
            'customer_name' => $transaction->customer_name ?? $bill?->customer_name,
            'note' => $transaction->order_note ?? $bill?->note,
            'user_id' => $transaction->user_id,
        ], $rows);
    }

    /**
     * Tautkan tiket dapur milik pesanan terbuka ke transaksi pelunasannya.
     */
    public function linkOpenBillTicket(OpenBill $bill, Transaction $transaction): ?KitchenTicket
    {
        $ticket = KitchenTicket::query()
            ->where('open_bill_id', $bill->id)
            ->where('status', '!=', KitchenTicket::STATUS_COMPLETED)
            ->latest('id')
            ->first();

        if (! $ticket) {
            // Pesanan hasil pisah bill sudah terwakili tiket dapur pesanan asal.
            if ($bill->skip_kitchen_ticket) {
                return null;
            }

            return $this->createForTransaction($transaction, $bill);
        }

        $ticket->update([
            'transaction_id' => $transaction->id,
            'open_bill_id' => null,
        ]);

        KitchenTicketsChanged::notify('updated', [$ticket->id], $bill->table_number);

        return $ticket;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function rowsFromOpenBill(OpenBill $bill): array
    {
        return $bill->items->map(fn ($item) => [
            'product_id' => $item->product_id,
            'product_name' => $item->product_name,
            'product_category' => $item->product_category,
            'qty' => (int) $item->qty,
            'note' => $item->note,
            'modifiers' => $item->modifiers,
        ])->values()->all();
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function create(array $attributes, array $rows): KitchenTicket
    {
        $ticket = RetryOnDuplicate::run(function () use ($attributes, $rows) {
            $ticket = KitchenTicket::create(array_merge($attributes, [
                'ticket_no' => KitchenTicket::nextTicketNo(),
                'status' => KitchenTicket::STATUS_PENDING,
            ]));

            $ticket->items()->createMany($rows);

            return $ticket->load('items');
        });

        KitchenTicketsChanged::notify('created', [$ticket->id], $ticket->table_number);

        return $ticket;
    }

    /**
     * Item tiket untuk ditampilkan di layar dapur.
     *
     * @return Collection<int, KitchenTicketItem>
     */
    public function itemsOf(KitchenTicket $ticket): Collection
    {
        return $ticket->items()->orderBy('id')->get();
    }
}
