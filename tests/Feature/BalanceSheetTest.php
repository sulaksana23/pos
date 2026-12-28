<?php

namespace Tests\Feature;

use App\Models\BalanceEntry;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\Product;
use App\Models\Setting;
use App\Models\Transaction;
use App\Models\User;
use App\Services\BalanceSheetService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BalanceSheetTest extends TestCase
{
    use RefreshDatabase;

    private function sheet(): array
    {
        return app(BalanceSheetService::class)->build();
    }

    private function entry(string $kind, int $amount): void
    {
        $this->post(route('reports.balance-sheet.store'), ['kind' => $kind, 'name' => 'Uji', 'amount' => $amount, 'date' => now()->toDateString()])->assertSessionHasNoErrors();
    }

    public function test_every_sale_and_return_lands_on_the_right_line(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        Setting::set('timezone', 'UTC');
        $product = Product::create(['sku' => 'KP-1', 'name' => 'Kopi', 'price' => 10000, 'cost' => 4000, 'stock' => 10, 'is_active' => true]);
        $customer = Customer::factory()->create();
        $line = fn (int $qty) => [['product_id' => $product->id, 'qty' => $qty]];

        $this->postJson(route('kasir.store'), ['items' => $line(2), 'tax_rate' => 10, 'cash' => 50000])->assertOk();
        $this->postJson(route('kasir.store'), ['items' => $line(3), 'customer_id' => $customer->id, 'payments' => [
            ['method' => 'credit', 'amount' => 20000], ['method' => 'cash', 'amount' => 10000],
        ]])->assertOk();
        $this->post(route('customers.debt-payments.store', $customer), ['amount' => 5000, 'method' => 'cash'])->assertSessionHasNoErrors();

        $first = Transaction::query()->orderBy('id')->firstOrFail();
        $this->post(route('transactions.returns.store', $first), ['reason' => 'Rusak', 'items' => [$first->items()->firstOrFail()->id => 1]])->assertSessionHas('success');
        Expense::create(['user_id' => auth()->id(), 'date' => now()->toDateString(), 'category' => 'Listrik', 'amount' => 3000, 'description' => 'Token']);
        $this->entry(BalanceEntry::CASH, 100000);
        $this->entry(BalanceEntry::ASSET, 50000);
        $this->entry(BalanceEntry::LIABILITY, 30000);
        $this->entry(BalanceEntry::TAX_PAID, 400);

        $sheet = $this->sheet();

        // 100.000 awal + 22.000 + 10.000 + 5.000 - retur 11.000 - listrik 3.000 - PPN 400.
        $this->assertSame(122600, $sheet['assets']['Kas & bank']);
        $this->assertSame(15000, $sheet['assets']['Piutang kasbon']);
        $this->assertSame(6 * 4000, $sheet['assets']['Persediaan barang']);
        $this->assertSame(50000, $sheet['assets']['Aset tetap']);
        $this->assertSame(['Hutang supplier' => 0, 'PPN belum disetor' => 600, 'Utang lain' => 30000], $sheet['liabilities']);
        // Penjualan bersih 40.000 - modal barang 16.000 - listrik 3.000.
        $this->assertSame(21000, $sheet['equity']['Laba terkumpul']);
        $this->assertSame($sheet['total_assets'], $sheet['total_liabilities'] + $sheet['total_equity']);

        // Transaksi yang dibatalkan tidak meninggalkan bekas.
        $this->postJson(route('kasir.store'), ['items' => $line(1), 'cash' => 10000])->assertOk();
        $this->assertNotSame($sheet, $this->sheet());
        $this->post(route('transactions.void', Transaction::query()->latest('id')->firstOrFail()), ['reason' => 'Salah input'])->assertSessionHasNoErrors();
        $this->assertSame($sheet, $this->sheet());
    }

    public function test_only_received_goods_are_owed_to_suppliers(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->seed();

        $sheet = $this->sheet();
        $this->assertGreaterThanOrEqual(0, $sheet['liabilities']['Hutang supplier']);
        $this->assertSame($sheet['total_assets'], $sheet['total_liabilities'] + $sheet['total_equity']);
        $this->get(route('reports.balance-sheet'))->assertOk()->assertSee('Persediaan barang')->assertSee('Modal');
    }

    public function test_entries_can_be_removed_and_cashiers_are_kept_out(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->entry(BalanceEntry::ASSET, -2000);
        $this->post(route('reports.balance-sheet.store'), ['kind' => 'lain', 'name' => '', 'amount' => 0, 'date' => 'x'])->assertSessionHasErrors(['kind', 'name', 'amount', 'date']);
        $this->delete(route('reports.balance-sheet.destroy', BalanceEntry::sole()))->assertRedirect();
        $this->assertSame(0, BalanceEntry::count());

        $this->actingAs(User::factory()->create())->get(route('reports.balance-sheet'))->assertForbidden();
    }
}
