<?php

namespace App\Services;

use App\Models\BalanceEntry;
use App\Models\Branch;
use App\Models\DebtPayment;
use App\Models\Expense;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchasePayment;
use App\Models\StockTransferItem;
use App\Models\Transaction;
use App\Models\TransactionItem;
use App\Models\TransactionPayment;
use App\Models\TransactionReturn;

/**
 * Neraca cabang ini per saat ini: aset, kewajiban, dan modal.
 */
class BalanceSheetService
{
    public function __construct(private readonly StockService $stock) {}

    /**
     * @return array{assets: array<string, int>, liabilities: array<string, int>, equity: array<string, int>, total_assets: int, total_liabilities: int, total_equity: int}
     */
    public function build(): array
    {
        $entries = BalanceEntry::query()->selectRaw('kind, SUM(amount) as total')->groupBy('kind')->pluck('total', 'kind');
        $entry = fn (string $kind): int => (int) ($entries[$kind] ?? 0);

        $sales = Transaction::query()->completed();
        $payments = fn () => TransactionPayment::query()->whereIn('transaction_id', (clone $sales)->select('id'));
        $credit = (int) $payments()->where('method', Transaction::PAYMENT_CREDIT)->sum('amount');
        $received = (int) $payments()->where('method', '!=', Transaction::PAYMENT_CREDIT)->sum('amount') - (int) (clone $sales)->sum('change');

        $returns = TransactionReturn::query()->whereIn('transaction_id', (clone $sales)->select('id'));
        $refunds = (int) (clone $returns)->sum('refund_total');
        $debtReduced = (int) (clone $returns)->sum('debt_reduction');
        $debtPaid = (int) DebtPayment::query()->sum('amount');
        $expenses = (int) Expense::query()->sum('amount');
        $supplierPaid = (int) PurchasePayment::query()->sum('amount');
        $tax = (int) (clone $sales)->sum('tax') - (int) (clone $returns)->sum('tax_share');
        $supplierDebt = $this->receivedFromSuppliers() - $supplierPaid;

        $assets = [
            'Kas & bank' => $entry(BalanceEntry::CASH) + $received + $debtPaid - ($refunds - $debtReduced) - $expenses - $supplierPaid - $entry(BalanceEntry::TAX_PAID),
            'Piutang kasbon' => $credit - $debtReduced - $debtPaid,
            'Persediaan barang' => $this->stockValue(),
            'Barang dalam pengiriman' => $this->onTheWayValue(),
            'Uang muka ke supplier' => max(0, -$supplierDebt),
            'Aset tetap' => $entry(BalanceEntry::ASSET),
        ];
        $liabilities = [
            'Hutang supplier' => max(0, $supplierDebt),
            'PPN belum disetor' => $tax - $entry(BalanceEntry::TAX_PAID),
            'Utang lain' => $entry(BalanceEntry::LIABILITY),
        ];

        $cost = (int) TransactionItem::query()->whereIn('transaction_id', (clone $sales)->select('id'))->selectRaw('SUM(cost * qty) as total')->value('total')
            - (int) (clone $returns)->sum('cost_total');
        $profit = (int) (clone $sales)->sum('total') - $refunds - $tax - $cost - $expenses;
        $totalEquity = array_sum($assets) - array_sum($liabilities);

        return [
            'assets' => $assets,
            'liabilities' => $liabilities,
            // Modal tidak dicatat tersendiri, jadi dihitung dari selisihnya.
            'equity' => ['Modal & penyesuaian' => $totalEquity - $profit, 'Laba terkumpul' => $profit],
            'total_assets' => array_sum($assets),
            'total_liabilities' => array_sum($liabilities),
            'total_equity' => $totalEquity,
        ];
    }

    /**
     * Nilai barang yang sudah datang dan tidak diretur. Barang yang belum datang belum menjadi hutang.
     */
    private function receivedFromSuppliers(): int
    {
        return (int) Purchase::query()->with('items')->get()->sum(fn (Purchase $purchase) => $purchase->items->sum(
            fn ($item) => $item->qty > 0 ? intdiv((int) $item->subtotal * (int) $item->received_qty, (int) $item->qty) : 0
        ) - (int) $purchase->returned_total);
    }

    private function stockValue(): int
    {
        return (int) $this->stock->localize(Product::query()->get(['id', 'price', 'wholesale_price', 'cost', 'stock']))
            ->sum(fn (Product $product) => max(0, $product->stock) * $product->cost);
    }

    /**
     * Kiriman yang belum diterima masih milik cabang pengirim.
     */
    private function onTheWayValue(): int
    {
        return (int) StockTransferItem::query()
            ->join('stock_transfers', 'stock_transfers.id', '=', 'stock_transfer_items.stock_transfer_id')
            ->join('products', 'products.id', '=', 'stock_transfer_items.product_id')
            ->where('stock_transfers.from_branch_id', Branch::currentId())
            ->where('stock_transfers.status', 'sent')
            ->selectRaw('SUM(stock_transfer_items.qty * products.cost) as total')
            ->value('total');
    }
}
