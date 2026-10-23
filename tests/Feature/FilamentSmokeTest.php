<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FilamentSmokeTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_pages_render_for_authenticated_user(): void
    {
        $this->actingAs(User::factory()->create());

        $paths = [
            '/admin',
            '/admin/categories', '/admin/categories/create',
            '/admin/customers', '/admin/customers/create',
            '/admin/products', '/admin/products/create',
            '/admin/purchases', '/admin/purchases/create',
            '/admin/sales', '/admin/sales/create',
            '/admin/stock-movements', '/admin/stock-movements/create',
            '/admin/stocks', '/admin/stocks/create',
            '/admin/suppliers', '/admin/suppliers/create',
            '/admin/users', '/admin/users/create',
            '/admin/warehouses', '/admin/warehouses/create',
            '/admin/pos',
            '/admin/laporan-harian',
        ];

        foreach ($paths as $path) {
            $this->get($path)->assertOk();
        }
    }

    public function test_guest_login_page_renders_with_branding(): void
    {
        $this->get('/admin/login')
            ->assertOk()
            ->assertSee('Masuk', escape: false)
            ->assertSee('Sistem Manajemen Toko & Gudang')
            ->assertSee('POS & Warehouse v1.0');
    }

    public function test_authenticated_user_is_redirected_away_from_login(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/admin/login')->assertRedirect();
    }
}
