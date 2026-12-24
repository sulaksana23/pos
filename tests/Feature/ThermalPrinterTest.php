<?php

namespace Tests\Feature;

use App\Models\KitchenTicket;
use App\Models\Product;
use App\Models\Setting;
use App\Models\Transaction;
use App\Models\User;
use App\Services\ThermalPrinter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mike42\Escpos\PrintConnectors\DummyPrintConnector;
use RuntimeException;
use Tests\TestCase;

class ThermalPrinterTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Data yang terkirim ke printer palsu (satu entri per pekerjaan cetak).
     *
     * @var array<int, string>
     */
    private array $printed = [];

    protected function setUp(): void
    {
        parent::setUp();

        Setting::set('store_name', 'Warung Uji');
        Setting::set('printer_host', '192.168.1.50');
        Setting::set('printer_port', '9100');
        Setting::set('printer_paper_width', '58');

        $printed = &$this->printed;
        $this->app->instance(ThermalPrinter::class, new ThermalPrinter(function () use (&$printed) {
            return new class($printed) extends DummyPrintConnector
            {
                /**
                 * @param  array<int, string>  $sink
                 */
                public function __construct(private array &$sink)
                {
                    parent::__construct();
                }

                public function finalize(): void
                {
                    $this->sink[] = $this->getData();
                    parent::finalize();
                }
            };
        }));
    }

    private function enablePrinter(bool $autoKitchen = false): void
    {
        Setting::set('printer_enabled', '1');
        Setting::set('printer_auto_kitchen', $autoKitchen ? '1' : '0');
    }

    private function makeProduct(): Product
    {
        return Product::create([
            'sku' => 'KP-001',
            'name' => 'Kopi Susu',
            'category' => 'Minuman',
            'price' => 18000,
            'cost' => 9000,
            'stock' => 10,
            'stock_alert' => 3,
            'is_active' => true,
        ]);
    }

    private function sell(User $user, Product $product): Transaction
    {
        $this->actingAs($user)->postJson(route('kasir.store'), [
            'items' => [['product_id' => $product->id, 'qty' => 2, 'note' => 'Tanpa gula']],
            'cash' => 50000,
            'order_type' => 'takeaway',
        ])->assertOk();

        return Transaction::latest('id')->firstOrFail();
    }

    public function test_receipt_is_printed_with_store_receipt_items_and_total(): void
    {
        $kasir = User::factory()->create();
        $transaction = $this->sell($kasir, $this->makeProduct());
        $this->enablePrinter();

        $this->actingAs($kasir)->postJson(route('transactions.print-thermal', $transaction))
            ->assertOk()
            ->assertJson(['printed' => true]);

        $this->assertCount(1, $this->printed);
        $bytes = $this->printed[0];
        $this->assertStringContainsString('Warung Uji', $bytes);
        $this->assertStringContainsString($transaction->receipt_no, $bytes);
        $this->assertStringContainsString('Kopi Susu', $bytes);
        $this->assertStringContainsString('Rp 36.000', $bytes);
        $this->assertStringContainsString(str_repeat('-', 32), $bytes);
        $this->assertStringNotContainsString(str_repeat('-', 33), $bytes);
    }

    public function test_kitchen_ticket_is_printed_with_ticket_no_items_and_modifiers(): void
    {
        $kasir = User::factory()->create();
        $this->sell($kasir, $this->makeProduct());
        $ticket = KitchenTicket::with('items')->firstOrFail();
        $ticket->items()->first()->update(['modifiers' => [['name' => 'Extra Shot', 'price' => 5000]]]);
        $this->enablePrinter();

        $this->actingAs($kasir)->post(route('kitchen.print-thermal', $ticket))
            ->assertRedirect()
            ->assertSessionHas('success');

        $bytes = $this->printed[0];
        $this->assertStringContainsString($ticket->ticket_no, $bytes);
        $this->assertStringContainsString('2x Kopi Susu', $bytes);
        $this->assertStringContainsString('Extra Shot', $bytes);
        $this->assertStringContainsString('Tanpa gula', $bytes);
    }

    public function test_disabled_printer_returns_422(): void
    {
        $kasir = User::factory()->create();
        $transaction = $this->sell($kasir, $this->makeProduct());

        $this->actingAs($kasir)->postJson(route('transactions.print-thermal', $transaction))
            ->assertStatus(422)
            ->assertJsonPath('message', 'Printer thermal belum diaktifkan di Pengaturan Toko.');

        $this->assertSame([], $this->printed);
    }

    public function test_unreachable_printer_returns_422_and_redirects_with_error(): void
    {
        $this->app->instance(ThermalPrinter::class, new ThermalPrinter(function () {
            throw new RuntimeException('Connection refused');
        }));
        $kasir = User::factory()->create();
        $transaction = $this->sell($kasir, $this->makeProduct());
        $this->enablePrinter();

        $this->actingAs($kasir)->postJson(route('transactions.print-thermal', $transaction))
            ->assertStatus(422)
            ->assertJsonPath('message', fn (string $message) => str_contains($message, 'tidak dapat dihubungi'));

        $this->actingAs($kasir)->post(route('transactions.print-thermal', $transaction))
            ->assertRedirect()
            ->assertSessionHas('error');
    }

    public function test_kasir_cannot_print_another_kasirs_transaction(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $transaction = $this->sell($owner, $this->makeProduct());
        $this->enablePrinter();

        $this->actingAs($other)->get(route('transactions.receipt', $transaction))->assertForbidden();
        $this->actingAs($other)->postJson(route('transactions.print-thermal', $transaction))->assertForbidden();

        $this->assertSame([], $this->printed);
    }

    public function test_kitchen_ticket_is_auto_printed_after_sale_when_enabled(): void
    {
        $this->enablePrinter(autoKitchen: true);

        $this->sell(User::factory()->create(), $this->makeProduct());

        $ticket = KitchenTicket::firstOrFail();
        $this->assertCount(1, $this->printed);
        $this->assertStringContainsString($ticket->ticket_no, $this->printed[0]);
        $this->assertStringContainsString('2x Kopi Susu', $this->printed[0]);
    }

    public function test_auto_print_failure_does_not_break_sale(): void
    {
        $this->app->instance(ThermalPrinter::class, new ThermalPrinter(function () {
            throw new RuntimeException('Connection refused');
        }));
        $this->enablePrinter(autoKitchen: true);

        $this->sell(User::factory()->create(), $this->makeProduct());

        $this->assertSame(1, Transaction::count());
        $this->assertSame(1, KitchenTicket::count());
    }

    public function test_no_auto_print_when_disabled(): void
    {
        $this->enablePrinter(autoKitchen: false);

        $this->sell(User::factory()->create(), $this->makeProduct());

        $this->assertSame([], $this->printed);
    }

    public function test_print_button_only_shown_when_printer_enabled(): void
    {
        $kasir = User::factory()->create();
        $transaction = $this->sell($kasir, $this->makeProduct());

        $this->actingAs($kasir)->get(route('transactions.receipt', $transaction))->assertOk()->assertDontSee('Cetak ke Printer');

        $this->enablePrinter();

        $this->actingAs($kasir)->get(route('transactions.receipt', $transaction))->assertOk()->assertSee('Cetak ke Printer');
        $this->actingAs($kasir)->get(route('transactions.show', $transaction))->assertOk()->assertSee('Cetak ke Printer');
        $this->actingAs($kasir)->get(route('kitchen.print', KitchenTicket::firstOrFail()))->assertOk()->assertSee('Cetak ke Printer');
    }

    public function test_admin_can_save_printer_settings(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->put(route('settings.update'), [
            'store_name' => 'Warung Uji',
            'default_tax_rate' => 0,
            'printer_enabled' => '1',
            'printer_host' => '10.0.0.9',
            'printer_port' => 9101,
            'printer_paper_width' => '80',
            'printer_auto_kitchen' => '1',
        ])->assertRedirect(route('settings.edit'));

        $this->assertTrue(Setting::printerEnabled());
        $this->assertSame('10.0.0.9', Setting::printerHost());
        $this->assertSame(9101, Setting::printerPort());
        $this->assertSame(48, Setting::printerLineChars());
        $this->assertTrue(Setting::printerAutoKitchen());

        $this->actingAs($admin)->put(route('settings.update'), [
            'store_name' => 'Warung Uji',
            'default_tax_rate' => 0,
            'printer_enabled' => '1',
            'printer_host' => '',
        ])->assertSessionHasErrors('printer_host');
    }
}
