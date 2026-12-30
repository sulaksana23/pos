<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\Concerns\BranchScope;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Promotion;
use App\Models\QrisCharge;
use App\Models\Setting;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Voucher;
use App\Support\Money;
use App\Support\RetryOnDuplicate;
use App\Support\StoreClock;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class SaleService
{
    public function __construct(private ModifierResolver $modifiers, private StockService $stock, private RecipeService $recipes) {}

    /**
     * Buat transaksi penjualan dalam transaksi database baru, dengan retry
     * bila nomor struk bentrok karena transaksi bersamaan.
     *
     * @param  array<int, array{product_id: int, qty: int, discount: int, note?: ?string, unit_id?: ?int}>  $lines
     * @param  array<int, array{method: string, amount: int, qris_charge_id?: ?int}>|null  $payments
     * @param  array{order_type?: string, table_number?: ?string, customer_name?: ?string, order_note?: ?string, customer_id?: ?int, redeem_points?: int, voucher_code?: ?string, client_id?: ?string, sold_at?: ?Carbon, expected_total?: ?int}  $order
     */
    public function createWithRetry(
        array $lines,
        int $cashInput,
        int $userId,
        string $paymentMethod = 'cash',
        int $discount = 0,
        float $taxRate = 0.0,
        ?array $payments = null,
        ?int $exchangeOfTransactionId = null,
        array $order = [],
    ): Transaction {
        return RetryOnDuplicate::transaction(fn () => $this->create(
            $lines,
            $cashInput,
            $userId,
            $paymentMethod,
            $discount,
            $taxRate,
            $payments,
            $exchangeOfTransactionId,
            $order,
        ));
    }

    /**
     * Buat transaksi dan potong stok. Harus dipanggil di dalam DB::transaction.
     *
     * @param  array<int, array{product_id: int, qty: int, discount: int, note?: ?string, modifier_ids?: ?array<int, int>, enforce_required_modifiers?: bool, unit_id?: ?int}>  $lines  baris item (produk sama dengan catatan berbeda tetap baris terpisah)
     * @param  array<int, array{method: string, amount: int, qris_charge_id?: ?int}>|null  $payments
     * @param  array{order_type?: string, table_number?: ?string, customer_name?: ?string, order_note?: ?string, customer_id?: ?int, redeem_points?: int, voucher_code?: ?string, client_id?: ?string, sold_at?: ?Carbon, expected_total?: ?int}  $order
     */
    public function create(
        array $lines,
        int $cashInput,
        int $userId,
        string $paymentMethod = 'cash',
        int $discount = 0,
        float $taxRate = 0.0,
        ?array $payments = null,
        ?int $exchangeOfTransactionId = null,
        array $order = [],
    ): Transaction {
        // Penjualan yang sama dikirim ulang karena jawaban sebelumnya tidak sampai ke kasir.
        if (! empty($order['client_id']) && $saved = Transaction::query()->where('client_id', $order['client_id'])->first()) {
            return $saved->load(['items', 'payments']);
        }

        $soldAt = $order['sold_at'] ?? null;
        // Barang penjualan offline sudah keluar dari toko, jadi stok kurang atau harga yang berubah
        // dicatat untuk diperiksa admin, bukan ditolak.
        $offline = $soldAt !== null;
        $review = [];
        $lines = array_values($lines);

        $units = ProductUnit::forLines($lines);

        // Total biji per produk untuk cek stok (produk sama bisa muncul di beberapa baris).
        $qtyByProduct = [];

        foreach ($lines as $line) {
            $productId = (int) $line['product_id'];
            $qtyByProduct[$productId] = ($qtyByProduct[$productId] ?? 0)
                + (int) $line['qty'] * ($units->get((int) ($line['unit_id'] ?? 0))->qty ?? 1);
        }

        $recipes = $this->recipes->of(array_keys($qtyByProduct));
        $needs = [];

        foreach ($recipes as $productId => $recipe) {
            foreach ($recipe as $item) {
                $needs[$item->ingredient_id] = ($needs[$item->ingredient_id] ?? 0) + $qtyByProduct[$productId] * $item->qty;
            }
        }

        // Kunci baris produk dan bahannya, urut id, agar stok aman dari transaksi bersamaan.
        $products = Product::whereIn('id', [...array_keys($qtyByProduct), ...array_keys($needs)])
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->load(['modifierGroups' => fn ($query) => $query->where('is_active', true)->with('modifiers')])
            ->keyBy('id');
        $this->stock->localize($products);

        foreach ($qtyByProduct as $productId => $qty) {
            $product = $products->get($productId);

            if (! $product) {
                abort(422, 'Produk tidak ditemukan.');
            }

            if (! $product->is_active) {
                abort(422, "Produk {$product->name} tidak aktif.");
            }

            if ($product->is_ingredient) {
                abort(422, "{$product->name} adalah bahan baku dan tidak dijual di kasir.");
            }

            if (! $recipes->has($productId) && $product->stock < $qty) {
                if (! $offline) {
                    abort(422, "Stok {$product->name} tidak cukup (tersisa {$product->stock}).");
                }

                $review[] = "stok minus: {$product->name}";
            }
        }

        foreach ($needs as $ingredientId => $qty) {
            $ingredient = $products[$ingredientId];

            if ($ingredient->stock < $qty) {
                if (! $offline) {
                    abort(422, "Bahan {$ingredient->name} tidak cukup (perlu {$qty}, tersisa {$ingredient->stock}).");
                }

                $review[] = "stok minus: {$ingredient->name}";
            }
        }

        $subtotal = 0;
        $itemDiscountTotal = 0;
        $itemRows = [];
        $promotions = Promotion::running($soldAt);

        foreach ($lines as $line) {
            $qty = (int) $line['qty'];
            $lineDiscount = (int) $line['discount'];
            $product = $products->get((int) $line['product_id']);
            $unit = $units->get((int) ($line['unit_id'] ?? 0));
            // Pak tersegel tidak punya pilihan varian, jadi grup wajib tidak berlaku.
            $resolved = $this->modifiers->resolve(
                $product,
                $line['modifier_ids'] ?? null,
                ($line['enforce_required_modifiers'] ?? true) && $unit === null,
            );
            $unitPrice = ($unit->price ?? $product->priceFor($qtyByProduct[$product->id])) + $resolved['extra'];
            $lineSubtotal = $unitPrice * $qty;

            if ($lineDiscount > $lineSubtotal) {
                abort(422, "Diskon item {$product->name} melebihi subtotal baris.");
            }

            $promotion = Promotion::best($promotions, $product, $unitPrice, $qty, $lineSubtotal - $lineDiscount);
            $lineDiscount += $promotion['discount'] ?? 0;

            $subtotal += $lineSubtotal;
            $itemDiscountTotal += $lineDiscount;
            $itemRows[] = [
                'product' => $product,
                'name' => $unit?->nameOn($product->name) ?? $product->name,
                'unit_qty' => $unit->qty ?? 1,
                'promotion' => $promotion ? $promotion['promotion']->name : null,
                'price' => $unitPrice,
                'modifiers' => $resolved['modifiers'],
                'qty' => $qty,
                'subtotal' => $lineSubtotal,
                'discount' => $lineDiscount,
                'note' => filled($line['note'] ?? null) ? trim((string) $line['note']) : null,
            ];
        }

        if ($discount > $subtotal - $itemDiscountTotal) {
            abort(422, 'Diskon transaksi tidak boleh melebihi subtotal setelah diskon item.');
        }

        $manualDiscount = $discount + array_sum(array_map(fn (array $line): int => (int) $line['discount'], $lines));
        $limit = Setting::maxCashierDiscount();

        if ($manualDiscount * 100 > $subtotal * $limit && ! User::query()->findOrFail($userId)->isAdmin()) {
            $allowed = Money::rupiah(intdiv($subtotal * $limit, 100));

            if (! $offline) {
                abort(422, "Diskon manual kasir paling banyak {$limit}% dari subtotal ({$allowed}). Minta admin untuk diskon lebih besar.");
            }

            $review[] = 'diskon manual '.Money::rupiah($manualDiscount)." melewati batas {$limit}% ({$allowed})";
        }

        // Voucher promo dihitung dari belanja setelah diskon item & transaksi.
        $voucher = null;
        $voucherDiscount = 0;

        if (filled($order['voucher_code'] ?? null)) {
            $voucher = Voucher::query()
                ->where('code', Voucher::normalizeCode((string) $order['voucher_code']))
                ->lockForUpdate()
                ->first();

            if (! $voucher) {
                abort(422, 'Kode voucher tidak ditemukan.');
            }

            $voucherBase = $subtotal - $itemDiscountTotal - $discount;
            $reason = $voucher->unavailableReason($voucherBase);

            if ($reason !== null) {
                abort(422, $reason);
            }

            $voucherDiscount = $voucher->discountFor($voucherBase);
        }

        $customer = null;

        if (! empty($order['customer_id'])) {
            $customer = Customer::query()->lockForUpdate()->find((int) $order['customer_id']);

            if (! $customer) {
                abort(422, 'Pelanggan tidak ditemukan.');
            }
        }

        // Tukar poin pelanggan menjadi potongan harga.
        $pointsRedeemed = max(0, (int) ($order['redeem_points'] ?? 0));
        $pointsDiscount = 0;

        if ($pointsRedeemed > 0) {
            $pointValue = Setting::loyaltyPointValue();

            if (! $customer) {
                abort(422, 'Pilih pelanggan untuk menukar poin.');
            }

            if ($pointValue === 0) {
                abort(422, 'Penukaran poin sedang tidak aktif.');
            }

            if ($pointsRedeemed > $customer->points) {
                abort(422, "Poin {$customer->name} tidak cukup (tersisa {$customer->points}).");
            }

            $pointsDiscount = $pointsRedeemed * $pointValue;

            if ($pointsDiscount > $subtotal - $itemDiscountTotal - $discount - $voucherDiscount) {
                abort(422, 'Potongan poin melebihi sisa belanja. Kurangi jumlah poin yang ditukar.');
            }
        }

        // Kolom transactions.discount menyimpan total diskon (item + transaksi + poin)
        // agar rumus total = subtotal - discount + tax tetap konsisten.
        $totalDiscount = $itemDiscountTotal + $discount + $voucherDiscount + $pointsDiscount;
        $tax = (int) round(($subtotal - $totalDiscount) * $taxRate / 100);
        $adjustment = $this->cashRounding($payments, $paymentMethod, $subtotal - $totalDiscount + $tax);
        $total = $subtotal - $totalDiscount + $tax - $adjustment;
        $gap = isset($order['expected_total']) ? $total - $order['expected_total'] : 0;

        if ($gap !== 0 && ! ($offline && $totalDiscount + $adjustment + $gap >= 0)) {
            abort(422, 'Harga atau promo sudah berubah: totalnya sekarang '.Money::rupiah($total).', di struk '.Money::rupiah($order['expected_total']).'. Muat ulang kasir, lalu tekan Perbaiki.');
        }

        if ($gap !== 0) {
            // Struknya sudah di tangan pelanggan, jadi totalnya mengikuti struk.
            $review[] = 'selisih harga '.Money::rupiah($gap).' mengikuti struk';
            $adjustment += $gap;
            $total -= $gap;
        }

        $totalDiscount += $adjustment;

        if ($payments !== null) {
            $nonCash = 0;
            $paid = 0;

            foreach ($payments as $payment) {
                $paid += $payment['amount'];

                if ($payment['method'] !== 'cash') {
                    $nonCash += $payment['amount'];
                }
            }

            if ($nonCash > $total) {
                abort(422, 'Pembayaran non-tunai melebihi total belanja.');
            }

            if ($paid < $total) {
                abort(422, 'Total pembayaran kurang dari total belanja.');
            }

            $change = $paid - $total;
            $cashColumn = $paid;
            $uniqueMethods = array_values(array_unique(array_column($payments, 'method')));
            $primaryMethod = count($uniqueMethods) > 1 ? 'mixed' : $uniqueMethods[0];
        } elseif ($paymentMethod !== 'cash') {
            // Pembayaran non-tunai selalu dianggap uang pas.
            $change = 0;
            $cashColumn = $total;
            $primaryMethod = $paymentMethod;
            $payments = [['method' => $paymentMethod, 'amount' => $total]];
        } else {
            if ($cashInput < $total) {
                abort(422, 'Jumlah tunai kurang dari total belanja.');
            }

            $change = $cashInput - $total;
            $cashColumn = $cashInput;
            $primaryMethod = 'cash';
            $payments = [['method' => 'cash', 'amount' => $cashInput]];
        }

        $credit = array_sum(array_column(
            array_filter($payments, fn (array $payment): bool => $payment['method'] === Transaction::PAYMENT_CREDIT),
            'amount',
        ));

        if ($credit > 0 && ! $customer) {
            abort(422, 'Pilih pelanggan dulu untuk mencatat kasbon.');
        }

        if ($credit > 0 && $customer->credit_limit !== null && $customer->debt + $credit > $customer->credit_limit) {
            abort(422, "Kasbon {$customer->name} melewati batas ".Money::rupiah($customer->credit_limit).' (utang sekarang '.Money::rupiah($customer->debt).').');
        }

        $prefix = $this->receiptPrefix($soldAt ?? now());

        $lastSequence = Transaction::withoutGlobalScope(BranchScope::class)->where('receipt_no', 'like', $prefix.'%')
            ->pluck('receipt_no')
            ->map(fn (string $receiptNo) => (int) substr($receiptNo, strlen($prefix)))
            ->max() ?? 0;

        $transaction = new Transaction([
            'receipt_no' => $prefix.str_pad((string) ($lastSequence + 1), 4, '0', STR_PAD_LEFT),
            'user_id' => $userId,
            'subtotal' => $subtotal,
            'discount' => $totalDiscount,
            'adjustment' => $adjustment,
            'tax_rate' => $taxRate,
            'tax' => $tax,
            'total' => $total,
            'cash' => $cashColumn,
            'change' => $change,
            'payment_method' => $primaryMethod,
            'order_type' => $order['order_type'] ?? (Branch::servesTables() ? 'dine_in' : 'takeaway'),
            'table_number' => filled($order['table_number'] ?? null) ? trim((string) $order['table_number']) : null,
            'customer_name' => filled($order['customer_name'] ?? null) ? trim((string) $order['customer_name']) : $customer?->name,
            'order_note' => filled($order['order_note'] ?? null) ? trim((string) $order['order_note']) : null,
            'status' => Transaction::STATUS_COMPLETED,
            'exchange_of_transaction_id' => $exchangeOfTransactionId,
            'customer_id' => $customer?->id,
            'points_earned' => $pointsEarned = $this->pointsEarned($customer, $total - $tax),
            'points_redeemed' => $pointsRedeemed,
            'points_discount' => $pointsDiscount,
            'voucher_id' => $voucher?->id,
            'voucher_code' => $voucher?->code,
            'voucher_discount' => $voucherDiscount,
            'client_id' => $order['client_id'] ?? null,
        ]);

        if ($soldAt !== null) {
            $transaction->created_at = $soldAt;
        }

        $transaction->save();

        $voucher?->increment('used_count');

        if ($customer && ($pointsEarned > 0 || $pointsRedeemed > 0 || $credit > 0)) {
            $customer->update([
                'points' => $customer->points - $pointsRedeemed + $pointsEarned,
                'debt' => $customer->debt + $credit,
            ]);
        }

        foreach ($payments as $payment) {
            if (isset($payment['qris_charge_id'])) {
                $this->useQrisCharge($payment, $transaction);
            }

            $transaction->payments()->create(['method' => $payment['method'], 'amount' => $payment['amount']]);
        }

        foreach ($itemRows as $row) {
            $product = $row['product'];

            $transaction->items()->create([
                'product_id' => $product->id,
                'product_name' => $row['name'],
                'product_category' => $product->category,
                'price' => $row['price'],
                'cost' => $this->recipes->unitCost($product, $recipes) * $row['unit_qty'],
                'qty' => $row['qty'],
                'subtotal' => $row['subtotal'],
                'discount' => $row['discount'],
                'note' => $row['note'],
                'modifiers' => $row['modifiers'],
                'promotion' => $row['promotion'],
                'unit_qty' => $row['unit_qty'],
            ]);

            $this->recipes->change($product->id, -$row['qty'] * $row['unit_qty']);
        }

        if ($manualDiscount > 0) {
            ActivityLog::record('transaction.discount', 'Diskon manual '.Money::rupiah($manualDiscount)." pada {$transaction->receipt_no}", $transaction, [
                'discount' => $manualDiscount,
                'subtotal' => $subtotal,
            ]);
        }

        if ($review !== []) {
            ActivityLog::record('transaction.offline_review', "Penjualan offline {$transaction->receipt_no}: ".implode('; ', $review), $transaction, [
                'receipt_gap' => $gap,
            ]);
        }

        return $transaction->load(['items', 'payments']);
    }

    /**
     * Potongan agar total yang seluruhnya dibayar tunai turun ke kelipatan pembulatan toko.
     *
     * @param  array<int, array{method: string, amount: int, qris_charge_id?: ?int}>|null  $payments
     */
    private function cashRounding(?array $payments, string $paymentMethod, int $total): int
    {
        $methods = $payments === null ? [$paymentMethod] : array_unique(array_column($payments, 'method'));
        $unit = Setting::cashRounding();

        return $methods === ['cash'] && $unit > 0 && $total > 0 ? $total % $unit : 0;
    }

    /**
     * Nomor struk mengikuti hari penjualannya. Cabang selain yang pertama memakai nomornya sendiri,
     * mis. TRX-2-20261224-0001, agar urutannya tidak bercampur.
     */
    private function receiptPrefix(Carbon $soldAt): string
    {
        $day = StoreClock::format($soldAt, 'Ymd');
        $branch = Branch::currentId();

        return $branch === Branch::MAIN ? "TRX-{$day}-" : "TRX-{$branch}-{$day}-";
    }

    /**
     * Pakai kode QRIS yang sudah dibayar untuk penjualan ini, sekali saja dan dengan nominal yang sama.
     *
     * @param  array{method: string, amount: int, qris_charge_id: int}  $payment
     */
    private function useQrisCharge(array $payment, Transaction $transaction): void
    {
        $charge = QrisCharge::query()->lockForUpdate()->find($payment['qris_charge_id']);

        $problem = match (true) {
            $charge === null => 'Kode QRIS tidak ditemukan.',
            $payment['method'] !== 'qris' || $charge->amount !== $payment['amount'] => 'Nominal QRIS tidak sama dengan pembayaran.',
            $charge->status !== QrisCharge::PAID => 'QRIS belum dibayar pelanggan.',
            $charge->transaction_id !== null => 'QRIS ini sudah dipakai untuk transaksi lain.',
            default => null,
        };

        if ($problem !== null) {
            abort(422, $problem);
        }

        $charge->update(['transaction_id' => $transaction->id]);
    }

    /**
     * Poin yang didapat dari belanja bersih (setelah diskon, sebelum pajak).
     */
    private function pointsEarned(?Customer $customer, int $netSpend): int
    {
        $earnPer = Setting::loyaltyEarnPer();

        if (! $customer || $earnPer === 0 || $netSpend <= 0) {
            return 0;
        }

        return intdiv($netSpend, $earnPer);
    }
}
