<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Stock;
use App\Models\Warehouse;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_paid_sale_deducts_stock_once_and_return_restores_it(): void
    {
        $this->actingAs(User::factory()->create());
        [$warehouse, $customer, $product] = $this->createSaleContext();
        Stock::create(['warehouse_id' => $warehouse->id, 'product_id' => $product->id, 'quantity' => 10, 'reserved_qty' => 2]);

        $sale = Sale::create([
            'invoice_no' => 'POS-TEST-001',
            'warehouse_id' => $warehouse->id,
            'customer_id' => $customer->id,
            'subtotal' => 30000,
            'total' => 30000,
            'payment_method' => 'cash',
            'status' => 'draft',
            'sold_at' => now(),
        ]);
        SaleItem::create(['sale_id' => $sale->id, 'product_id' => $product->id, 'qty' => 3, 'price' => 10000, 'discount' => 0, 'subtotal' => 30000]);

        $sale->update(['status' => 'paid']);

        $this->assertSame(7, Stock::first()->fresh()->quantity);
        $this->assertDatabaseCount('stock_movements', 1);
        $this->assertDatabaseHas('stock_movements', ['reference' => 'POS-TEST-001', 'qty' => 3, 'type' => 'out']);

        $sale->update(['status' => 'cancelled']);

        $this->assertSame(10, Stock::first()->fresh()->quantity);
        $this->assertDatabaseCount('stock_movements', 2);
    }

    public function test_direct_paid_sale_adjusts_stock_when_items_are_created(): void
    {
        $this->actingAs(User::factory()->create());
        [$warehouse, $customer, $product] = $this->createSaleContext();
        Stock::create(['warehouse_id' => $warehouse->id, 'product_id' => $product->id, 'quantity' => 10, 'reserved_qty' => 0]);

        $sale = Sale::create([
            'invoice_no' => 'POS-TEST-002',
            'warehouse_id' => $warehouse->id,
            'customer_id' => $customer->id,
            'subtotal' => 10000,
            'total' => 10000,
            'payment_method' => 'cash',
            'status' => 'paid',
            'sold_at' => now(),
        ]);
        SaleItem::create(['sale_id' => $sale->id, 'product_id' => $product->id, 'qty' => 2, 'price' => 5000, 'discount' => 0, 'subtotal' => 10000]);

        $this->assertSame(8, Stock::first()->fresh()->quantity);
        $this->assertDatabaseCount('stock_movements', 1);
    }

    private function createSaleContext(): array
    {
        $warehouse = Warehouse::create(['code' => 'WH-TEST', 'name' => 'Gudang Test', 'is_active' => true]);
        $customer = Customer::create(['code' => 'CUST-TEST', 'name' => 'Customer Test', 'type' => 'retail', 'is_active' => true]);
        $product = Product::create(['sku' => 'SKU-TEST', 'name' => 'Produk Test', 'unit' => 'pcs', 'cost_price' => 5000, 'sell_price' => 10000, 'stock_alert' => 2, 'is_active' => true]);

        return [$warehouse, $customer, $product];
    }
}
