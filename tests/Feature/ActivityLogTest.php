<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Product;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ActivityLogTest extends TestCase
{
    use RefreshDatabase;

    private function makeProduct(): Product
    {
        return Product::create([
            'sku' => 'KP-001',
            'name' => 'Kopi Susu',
            'price' => 18000,
            'cost' => 9000,
            'stock' => 10,
            'stock_alert' => 3,
            'is_active' => true,
        ]);
    }

    private function makeSale(User $user, Product $product): Transaction
    {
        $transaction = Transaction::create([
            'receipt_no' => 'TRX-20261224-0001',
            'user_id' => $user->id,
            'subtotal' => 36000,
            'discount' => 0,
            'tax_rate' => 0,
            'tax' => 0,
            'total' => 36000,
            'cash' => 36000,
            'change' => 0,
            'payment_method' => 'cash',
            'status' => Transaction::STATUS_COMPLETED,
        ]);

        $transaction->items()->create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'price' => $product->price,
            'cost' => $product->cost,
            'qty' => 2,
            'subtotal' => 36000,
        ]);

        return $transaction;
    }

    public function test_void_is_recorded_in_audit_log(): void
    {
        $admin = User::factory()->admin()->create();
        $transaction = $this->makeSale(User::factory()->create(), $this->makeProduct());

        $this->actingAs($admin)->post(route('transactions.void', $transaction), ['reason' => 'Salah input']);

        $log = ActivityLog::where('action', 'transaction.void')->sole();
        $this->assertSame($admin->id, $log->user_id);
        $this->assertTrue($log->subject->is($transaction));
        $this->assertSame('Salah input', $log->properties['reason']);
    }

    public function test_price_change_is_recorded_but_other_edits_are_not(): void
    {
        $admin = User::factory()->admin()->create();
        $product = $this->makeProduct();
        $payload = ['sku' => 'KP-001', 'name' => 'Kopi Susu', 'price' => 18000, 'cost' => 9000, 'stock' => 10, 'stock_alert' => 3, 'is_active' => 1];

        $this->actingAs($admin)->put(route('products.update', $product), [...$payload, 'name' => 'Kopi Susu Aren']);
        $this->assertSame(0, ActivityLog::count());

        $this->actingAs($admin)->put(route('products.update', $product), [...$payload, 'price' => 20000]);

        $log = ActivityLog::where('action', 'product.price_change')->sole();
        $this->assertSame(['price' => 18000, 'cost' => 9000], $log->properties['before']);
        $this->assertSame(['price' => 20000, 'cost' => 9000], $log->properties['after']);
    }

    public function test_user_role_change_is_recorded_without_password_value(): void
    {
        $admin = User::factory()->admin()->create();
        $kasir = User::factory()->create(['name' => 'Budi']);

        $this->actingAs($admin)->put(route('users.update', $kasir), [
            'name' => 'Budi',
            'email' => $kasir->email,
            'role' => User::ROLE_ADMIN,
            'active' => 1,
            'password' => 'rahasia-baru-123',
            'password_confirmation' => 'rahasia-baru-123',
        ])->assertRedirect(route('users.index'));

        $log = ActivityLog::where('action', 'user.update')->sole();
        $this->assertEqualsCanonicalizing(['role', 'password'], $log->properties['changed']);
        $this->assertSame(User::ROLE_ADMIN, $log->properties['after']['role']);
        $this->assertStringNotContainsString('rahasia-baru-123', json_encode($log->properties));
    }

    public function test_settings_change_is_recorded(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->put(route('settings.update'), [
            'store_name' => 'Toko Baru',
            'default_tax_rate' => 11,
        ]);

        $log = ActivityLog::where('action', 'settings.update')->sole();
        $this->assertSame('Toko Baru', $log->properties['after']['store_name']);
    }

    public function test_only_admin_can_view_audit_log_and_filter_by_action(): void
    {
        $admin = User::factory()->admin()->create();
        $kasir = User::factory()->create();

        $this->actingAs($admin);
        ActivityLog::record('settings.update', 'Ubah pengaturan toko');
        ActivityLog::record('product.delete', 'Hapus produk Teh Botol');

        $this->actingAs($kasir)->get(route('activity-logs.index'))->assertForbidden();

        $this->actingAs($admin)->get(route('activity-logs.index', ['action' => 'product.delete']))
            ->assertOk()
            ->assertSee('Hapus produk Teh Botol')
            ->assertDontSee('Ubah pengaturan toko');
    }
}
