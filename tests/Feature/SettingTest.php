<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Setting;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SettingTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_update_store_settings(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('settings.edit'))
            ->assertOk()
            ->assertSee('Pengaturan Toko');

        $this->actingAs($admin)->put(route('settings.update'), [
            'store_name' => '  Kedai Bayu  ',
            'store_address' => 'Jl. Raya Denpasar No. 10',
            'store_phone' => '0812-3456-7890',
            'receipt_footer' => 'Sampai jumpa lagi!',
            'default_tax_rate' => 11,
        ])->assertRedirect(route('settings.edit'))
            ->assertSessionHas('success');

        $this->assertSame('Kedai Bayu', Setting::get('store_name'));
        $this->assertSame('Jl. Raya Denpasar No. 10', Setting::get('store_address'));
        $this->assertSame('0812-3456-7890', Setting::get('store_phone'));
        $this->assertSame('Sampai jumpa lagi!', Setting::get('receipt_footer'));
        $this->assertSame('11', Setting::get('default_tax_rate'));
    }

    public function test_settings_are_used_by_receipt_login_page_and_cashier_default_tax(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->put(route('settings.update'), [
            'store_name' => 'Kedai Bayu',
            'store_address' => 'Jl. Contoh No. 1',
            'store_phone' => '0361-123456',
            'receipt_footer' => 'Terima kasih!',
            'default_tax_rate' => 11,
        ])->assertRedirect(route('settings.edit'));

        $product = Product::create([
            'sku' => 'SKU-1',
            'name' => 'Kopi',
            'price' => 18000,
            'cost' => 9000,
            'stock' => 5,
        ]);

        $transaction = Transaction::create([
            'receipt_no' => 'TRX-SET-0001',
            'user_id' => $admin->id,
            'subtotal' => 18000,
            'discount' => 0,
            'tax_rate' => 0,
            'tax' => 0,
            'total' => 18000,
            'cash' => 20000,
            'change' => 2000,
        ]);
        $transaction->items()->create([
            'product_id' => $product->id,
            'product_name' => 'Kopi',
            'price' => 18000,
            'cost' => 9000,
            'qty' => 1,
            'subtotal' => 18000,
        ]);

        $this->actingAs($admin)->get(route('transactions.receipt', $transaction))
            ->assertOk()
            ->assertSee('Kedai Bayu')
            ->assertSee('Jl. Contoh No. 1')
            ->assertSee('0361-123456')
            ->assertSee('Terima kasih!');

        $this->actingAs($admin)->get(route('kasir'))
            ->assertOk()
            ->assertViewHas('defaultTaxRate', fn ($rate) => (float) $rate === 11.0);

        $this->post('/logout');
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Kedai Bayu');
    }

    public function test_setting_validation_rejects_invalid_input(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->put(route('settings.update'), [
            'store_name' => '',
            'default_tax_rate' => 150,
        ])->assertSessionHasErrors(['store_name', 'default_tax_rate']);

        $this->actingAs($admin)->put(route('settings.update'), [
            'store_name' => 'Toko',
            'default_tax_rate' => -1,
        ])->assertSessionHasErrors('default_tax_rate');
    }

    public function test_kasir_cannot_access_settings(): void
    {
        $kasir = User::factory()->create();

        $this->actingAs($kasir)->get(route('settings.edit'))->assertForbidden();
        $this->actingAs($kasir)->put(route('settings.update'), [
            'store_name' => 'Hack',
            'default_tax_rate' => 0,
        ])->assertForbidden();

        $this->assertNull(Setting::get('store_name'));
    }
}
