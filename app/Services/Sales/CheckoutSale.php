<?php

namespace App\Services\Sales;

use App\Contracts\Sales\SaleRepository;
use App\Data\CheckoutSaleData;
use App\Models\Sale;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class CheckoutSale
{
    private const PAYMENT_METHODS = ['cash', 'transfer', 'qris', 'debit', 'credit'];

    public function __construct(
        private readonly SaleRepository $sales,
    ) {}

    public function handle(CheckoutSaleData $data): Sale
    {
        return DB::transaction(function () use ($data): Sale {
            if (!$this->sales->findActiveWarehouse($data->warehouseId)) {
                throw ValidationException::withMessages([
                    'warehouse_id' => 'Gudang tidak ditemukan atau tidak aktif.',
                ]);
            }

            if ($data->customerId && !$this->sales->findActiveCustomer($data->customerId)) {
                throw ValidationException::withMessages([
                    'customer_id' => 'Pelanggan tidak ditemukan atau tidak aktif.',
                ]);
            }

            if (!in_array($data->paymentMethod, self::PAYMENT_METHODS, true)) {
                throw ValidationException::withMessages([
                    'payment_method' => 'Metode pembayaran tidak tersedia.',
                ]);
            }

            if ($data->userId < 1) {
                throw ValidationException::withMessages([
                    'checkout' => 'Sesi kasir tidak valid. Silakan masuk kembali.',
                ]);
            }

            if ($data->notes !== '' && mb_strlen($data->notes) > 1000) {
                throw ValidationException::withMessages([
                    'notes' => 'Catatan maksimal 1.000 karakter.',
                ]);
            }

            if ($data->items === []) {
                throw ValidationException::withMessages([
                    'cart' => 'Keranjang masih kosong.',
                ]);
            }

            $normalized = $this->normalizeItems($data->items);
            $products = $this->sales->findActiveProducts(
                array_column($normalized, 'product_id'),
            );

            if ($products->count() !== count($normalized)) {
                throw ValidationException::withMessages([
                    'cart' => 'Ada produk yang sudah dihapus atau dinonaktifkan. Muat ulang keranjang.',
                ]);
            }

            $saleItems = [];
            $subtotalCents = 0;

            foreach ($normalized as $item) {
                $product = $products->get($item['product_id']);
                $priceCents = $this->toCents($product->sell_price, 'cart');
                $discountCents = $this->toCents($item['discount'], 'cart');

                if ($discountCents > $priceCents) {
                    throw ValidationException::withMessages([
                        'cart' => "Diskon produk {$product->name} melebihi harga satuan.",
                    ]);
                }

                $lineSubtotalCents = ($priceCents - $discountCents) * $item['qty'];
                $subtotalCents += $lineSubtotalCents;

                $saleItems[] = [
                    'product_id' => $product->id,
                    'qty' => $item['qty'],
                    'price' => $this->fromCents($priceCents),
                    'discount' => $this->fromCents($discountCents),
                    'subtotal' => $this->fromCents($lineSubtotalCents),
                ];
            }

            $discountCents = $this->toCents($data->discount, 'discount');
            $taxCents = $this->toCents($data->tax, 'tax');
            $paidCents = $this->toCents($data->paidAmount, 'paid_amount');
            $totalCents = max(0, $subtotalCents - $discountCents + $taxCents);

            if ($paidCents < $totalCents) {
                throw ValidationException::withMessages([
                    'paid_amount' => 'Nominal pembayaran kurang dari total transaksi.',
                ]);
            }

            $invoice = 'POS-' . now()->format('Ymd') . '-' . Str::upper(Str::random(6));
            $sale = $this->sales->create([
                'invoice_no' => $invoice,
                'barcode' => $invoice,
                'warehouse_id' => $data->warehouseId,
                'customer_id' => $data->customerId,
                'user_id' => $data->userId,
                'subtotal' => $this->fromCents($subtotalCents),
                'discount' => $this->fromCents($discountCents),
                'tax' => $this->fromCents($taxCents),
                'total' => $this->fromCents($totalCents),
                'paid_amount' => $this->fromCents($paidCents),
                'change_amount' => $this->fromCents($paidCents - $totalCents),
                'payment_method' => $data->paymentMethod,
                'status' => 'draft',
                'sold_at' => now(),
                'notes' => $data->notes,
            ]);

            $this->sales->createItems($sale, $saleItems);

            // The existing SaleObserver deducts stock on the draft → paid transition.
            return $this->sales->markPaid($sale);
        });
    }

    /**
     * @return array<int, array{product_id:int, qty:int, discount:mixed}>
     */
    private function normalizeItems(array $items): array
    {
        $normalized = [];
        $seenProductIds = [];

        foreach ($items as $item) {
            $productId = filter_var($item['product_id'] ?? null, FILTER_VALIDATE_INT);
            $quantity = filter_var($item['qty'] ?? null, FILTER_VALIDATE_INT);

            if (!$productId || !$quantity || $quantity < 1) {
                throw ValidationException::withMessages([
                    'cart' => 'Produk atau jumlah di keranjang tidak valid.',
                ]);
            }

            if (isset($seenProductIds[$productId])) {
                throw ValidationException::withMessages([
                    'cart' => 'Produk yang sama terduplikasi di keranjang. Muat ulang keranjang.',
                ]);
            }

            $seenProductIds[$productId] = true;
            $normalized[] = [
                'product_id' => $productId,
                'qty' => $quantity,
                'discount' => $item['discount'] ?? 0,
            ];
        }

        return $normalized;
    }

    private function toCents(mixed $amount, string $field): int
    {
        $amount = trim((string) $amount);

        if (!preg_match('/^\d+(?:\.\d{1,2})?$/', $amount)) {
            throw ValidationException::withMessages([
                $field => 'Nominal harus berupa angka positif dengan maksimal 2 angka desimal.',
            ]);
        }

        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');

        return ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');
    }

    private function fromCents(int $amount): string
    {
        return intdiv($amount, 100) . '.' . str_pad(
            (string) ($amount % 100),
            2,
            '0',
            STR_PAD_LEFT,
        );
    }
}
