<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Promotion;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_main_page_opens_with_the_demo_data(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->actingAs(User::firstWhere('email', 'admin@pos.test'));

        $pages = [
            'dashboard', 'kasir', 'transactions', 'products', 'promotions', 'suppliers', 'purchases', 'purchases/create',
            'tables', 'reservations', 'kitchen', 'customers', 'users', 'branches', 'reports', 'reports/cash-flow', 'settings',
        ];

        foreach ($pages as $page) {
            $this->assertSame(200, $this->get('/'.$page)->getStatusCode(), "Halaman {$page} gagal dibuka.");
        }
    }

    public function test_seeding_twice_adds_nothing(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(2, Branch::count());
        $this->assertSame(4, Supplier::count());
        $this->assertSame(2, Promotion::count());
    }
}
