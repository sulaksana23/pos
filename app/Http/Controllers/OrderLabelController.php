<?php

namespace App\Http\Controllers;

use App\Models\KitchenTicket;
use App\Models\KitchenTicketItem;
use App\Models\Setting;
use App\Models\Transaction;
use App\Models\TransactionItem;
use App\Support\StoreClock;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Stiker gelas atau kemasan: satu label per barang, bernomor dalam satu pesanan.
 */
class OrderLabelController extends Controller
{
    public function transaction(Request $request, Transaction $transaction): View
    {
        abort_unless($request->user()->isAdmin() || $transaction->user_id === $request->user()->id, 403);

        return $this->render($transaction->receipt_no, $transaction->orderLabel(), $transaction->created_at, $transaction->items);
    }

    public function kitchenTicket(KitchenTicket $kitchenTicket): View
    {
        return $this->render($kitchenTicket->ticket_no, $kitchenTicket->orderLabel(), $kitchenTicket->created_at, $kitchenTicket->items);
    }

    /**
     * @param  Collection<int, covariant KitchenTicketItem|TransactionItem>  $items
     */
    private function render(string $number, string $label, ?CarbonInterface $at, Collection $items): View
    {
        $total = (int) $items->sum('qty');
        $labels = [];

        foreach ($items as $item) {
            // Nama pilihannya saja; stiker tidak memuat harga.
            $options = implode(', ', array_column($item->modifiers ?? [], 'name'));

            for ($copy = 0; $copy < $item->qty; $copy++) {
                $labels[] = [
                    'name' => $item->product_name,
                    'options' => $options,
                    'note' => (string) $item->note,
                    'number' => count($labels) + 1,
                ];
            }
        }

        return view('order-labels', [
            'storeName' => Setting::storeName(),
            'number' => $number,
            'orderLabel' => $label,
            'time' => StoreClock::format($at, 'H:i'),
            'labels' => $labels,
            'total' => $total,
        ]);
    }
}
