<?php
namespace App\Filament\Pages;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Stock;
use App\Models\Warehouse;
use App\Models\Customer;
use App\Models\Category;
use Filament\Pages\Page;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Filament\Notifications\Notification;

class Pos extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-shopping-cart';
    protected static string|\UnitEnum|null $navigationGroup = 'POS';
    protected static ?string $title = 'Kasir POS';
    protected static ?string $slug = 'pos';
    protected string $view = 'filament.pages.pos';

    public ?int $warehouse_id = null;
    public ?int $customer_id = null;
    public string $search = '';
    public array $cart = [];
    public float $discount = 0;
    public float $tax = 0;
    public float $paid_amount = 0;
    public string $payment_method = 'cash';
    public string $notes = '';

    public $searchResults = [];
    public ?int $activeCategory = null;

    public function mount(): void
    {
        $this->warehouse_id = Warehouse::where('is_active', true)->value('id');
        $this->customer_id = Customer::where('code','CUST-WALKIN')->value('id') ?? Customer::first()?->id;
    }

    public function updatedWarehouseId($value, $oldValue): void
    {
        if ($this->cart !== [] && (int) $value !== (int) $oldValue) {
            $this->warehouse_id = $oldValue;
            Notification::make()
                ->title('Gudang tidak bisa diganti saat keranjang terisi')
                ->body('Kosongkan keranjang terlebih dahulu agar stok tetap konsisten.')
                ->warning()
                ->send();
        }
    }

    public function updatedSearch(): void
    {
        if (strlen($this->search) < 2) {
            $this->searchResults = [];
            return;
        }
        // barcode exact match auto add
        $barcodeProduct = Product::where('barcode', $this->search)->orWhere('sku', $this->search)->first();
        if ($barcodeProduct && $barcodeProduct->is_active) {
            $this->addToCart($barcodeProduct->id);
            $this->search = '';
            $this->searchResults = [];
            return;
        }
        $this->searchResults = Product::where('is_active', true)
            ->where(function ($q) {
                $q->where('name','like',"%{$this->search}%")
                    ->orWhere('sku','like',"%{$this->search}%")
                    ->orWhere('barcode','like',"%{$this->search}%");
            })
            ->with(['category'])
            ->limit(10)->get(['id','sku','name','sell_price','barcode','image','category_id'])->toArray();
    }

    public function addToCart(int $productId): void
    {
        $product = Product::find($productId);
        if (!$product || !$product->is_active) {
            Notification::make()->title('Produk tidak aktif!')->danger()->send();
            return;
        }
        // stock check
        if ($this->warehouse_id) {
            $stock = $this->availableStock($productId);
            $inCart = collect($this->cart)->firstWhere('product_id', $productId)['qty'] ?? 0;
            if ($stock <= $inCart) {
                Notification::make()->title('Stok tidak cukup! Sisa: '.$stock)->danger()->send();
                return;
            }
        }
        $key = (string)$productId;
        if (isset($this->cart[$key])) {
            // check stock again for increment
            if ($this->warehouse_id) {
                $stock = $this->availableStock($productId);
                if ($this->cart[$key]['qty'] + 1 > $stock) {
                    Notification::make()->title('Stok tidak cukup! Max: '.$stock)->danger()->send();
                    return;
                }
            }
            $this->cart[$key]['qty']++;
            $this->cart[$key]['subtotal'] = ($this->cart[$key]['price'] - $this->cart[$key]['discount']) * $this->cart[$key]['qty'];
        } else {
            $this->cart[$key] = [
                'product_id' => $product->id,
                'sku' => $product->sku,
                'name' => $product->name,
                'price' => (float)$product->sell_price,
                'discount' => 0,
                'qty' => 1,
                'subtotal' => (float)$product->sell_price,
            ];
        }
        $this->searchResults = [];
        $this->search = '';
    }

    public function updateQty(string $key, int $qty): void
    {
        if ($qty < 1) { unset($this->cart[$key]); return; }
        if (isset($this->cart[$key])) {
            // stock check
            if ($this->warehouse_id) {
                $stock = $this->availableStock($this->cart[$key]['product_id']);
                if ($qty > $stock) {
                    Notification::make()->title('Stok tidak cukup! Max: '.$stock)->danger()->send();
                    return;
                }
            }
            $this->cart[$key]['qty'] = $qty;
            $this->cart[$key]['subtotal'] = ($this->cart[$key]['price'] - $this->cart[$key]['discount']) * $qty;
        }
    }

    public function updateDiscount(string $key, float $discount): void
    {
        if (isset($this->cart[$key])) {
            $this->cart[$key]['discount'] = max(0, $discount);
            $this->cart[$key]['subtotal'] = ($this->cart[$key]['price'] - $this->cart[$key]['discount']) * $this->cart[$key]['qty'];
        }
    }

    public function removeItem(string $key): void
    {
        unset($this->cart[$key]);
    }

    public function getSubtotalProperty(): float
    {
        return collect($this->cart)->sum('subtotal');
    }

    public function getTotalProperty(): float
    {
        $subtotal = $this->subtotal;
        return max(0, $subtotal - $this->discount + $this->tax);
    }

    public function getChangeProperty(): float
    {
        return max(0, $this->paid_amount - $this->total);
    }

    public function pay(): void
    {
        if (empty($this->cart)) {
            Notification::make()->title('Keranjang kosong!')->danger()->send();
            return;
        }
        if (!$this->warehouse_id) {
            Notification::make()->title('Pilih gudang!')->danger()->send();
            return;
        }
        $this->discount = max(0, (float) $this->discount);
        $this->tax = max(0, (float) $this->tax);
        $this->paid_amount = max(0, (float) $this->paid_amount);

        if ($this->paid_amount < $this->total) {
            Notification::make()->title('Bayar kurang! Total: Rp '.number_format($this->total,0,',','.'))->danger()->send();
            return;
        }
        $invoice = 'POS-' . now()->format('Ymd') . '-' . strtoupper(Str::random(6));
        try {
            DB::transaction(function () use ($invoice): void {
                $sale = Sale::create([
                    'invoice_no' => $invoice,
                    'barcode' => $invoice,
                    'warehouse_id' => $this->warehouse_id,
                    'customer_id' => $this->customer_id,
                    'user_id' => auth()->id(),
                    'subtotal' => $this->subtotal,
                    'discount' => $this->discount,
                    'tax' => $this->tax,
                    'total' => $this->total,
                    'paid_amount' => $this->paid_amount,
                    'change_amount' => $this->change,
                    'payment_method' => $this->payment_method,
                    'status' => 'draft',
                    'sold_at' => now(),
                    'notes' => $this->notes,
                ]);

                foreach ($this->cart as $item) {
                    SaleItem::create([
                        'sale_id' => $sale->id,
                        'product_id' => $item['product_id'],
                        'qty' => $item['qty'],
                        'price' => $item['price'],
                        'discount' => $item['discount'],
                        'subtotal' => $item['subtotal'],
                    ]);
                }

                // Items exist before the status changes, so the observer performs one stock deduction.
                $sale->update(['status' => 'paid']);
            });
        } catch (\Throwable $e) {
            Notification::make()
                ->title('Transaksi gagal diproses')
                ->body('Stok mungkin berubah. Muat ulang keranjang lalu coba lagi.')
                ->danger()
                ->send();
            report($e);
            return;
        }

        Notification::make()->title('Transaksi berhasil! ' . $invoice)->success()->send();

        // reset cart but keep warehouse/customer
        $this->cart = [];
        $this->discount = 0;
        $this->tax = 0;
        $this->paid_amount = 0;
        $this->notes = '';
        $this->dispatch('pos-paid', invoice: $invoice);
    }

    public function clearCart(): void
    {
        $this->cart = [];
        $this->discount = 0;
        $this->tax = 0;
        $this->paid_amount = 0;
        $this->notes = '';
    }

    public function setCategory(?int $categoryId): void
    {
        $this->activeCategory = $categoryId;
    }

    protected function getViewData(): array
    {
        $productsQuery = Product::query()
            ->with(['category'])
            ->where('is_active', true);

        if ($this->activeCategory) {
            $productsQuery->where('category_id', $this->activeCategory);
        }

        if (strlen($this->search) >= 2) {
            $productsQuery->where(function ($q) {
                $q->where('name', 'like', '%' . $this->search . '%')
                    ->orWhere('sku', 'like', '%' . $this->search . '%')
                    ->orWhere('barcode', 'like', '%' . $this->search . '%');
            });
        }

        $products = $productsQuery->orderBy('name')->get()->map(function ($product) {
            $stock = 0;
            if ($this->warehouse_id) {
                $stock = Stock::where('warehouse_id', $this->warehouse_id)
                    ->where('product_id', $product->id)
                    ->first();

                $stock = $stock?->available ?? 0;
            }

            return [
                'id' => $product->id,
                'sku' => $product->sku,
                'name' => $product->name,
                'sell_price' => (float) $product->sell_price,
                'barcode' => $product->barcode,
                'image' => $product->image,
                'category_id' => $product->category_id,
                'category_name' => $product->category?->name,
                'stock' => $stock,
            ];
        });

        return [
            'warehouses' => Warehouse::where('is_active', true)->get(['id','name','code']),
            'customers' => Customer::where('is_active', true)->get(['id','name','code']),
            'categories' => Category::where('is_active', true)->orderBy('name')->get(['id','name']),
            'products' => $products,
        ];
    }

    private function availableStock(int $productId): int
    {
        if (!$this->warehouse_id) {
            return 0;
        }

        $stock = Stock::where('warehouse_id', $this->warehouse_id)
            ->where('product_id', $productId)
            ->first();

        return max(0, (int) ($stock?->available ?? 0));
    }
}
