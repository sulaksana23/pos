<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\StockAdjustment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class BulkStockTest extends TestCase
{
    use RefreshDatabase;

    private function makeProduct(array $attributes = []): Product
    {
        return Product::create(array_merge([
            'sku' => 'KP-001',
            'name' => 'Kopi Susu',
            'category' => 'Minuman',
            'price' => 18000,
            'cost' => 9000,
            'stock' => 10,
            'stock_alert' => 3,
            'is_active' => true,
        ], $attributes));
    }

    private function csv(string $content): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('stok.csv', $content);
    }

    public function test_admin_can_export_stock_csv(): void
    {
        $admin = User::factory()->admin()->create();
        $this->makeProduct();
        $this->makeProduct(['sku' => 'TH-001', 'name' => 'Teh Manis', 'stock' => 4, 'stock_alert' => 2]);

        $response = $this->actingAs($admin)->get(route('stock-adjustments.export'));

        $response->assertOk();
        $response->assertHeader('content-type', 'text/csv; charset=UTF-8');

        $content = $response->streamedContent();

        $this->assertStringContainsString('sku,nama,stok,stok_minimum', $content);
        $this->assertStringContainsString('KP-001,"Kopi Susu",10,3', $content);
        $this->assertStringContainsString('TH-001,"Teh Manis",4,2', $content);
    }

    public function test_admin_can_import_stock_csv_and_adjustments_are_recorded(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Admin Toko']);
        $kopi = $this->makeProduct(['stock' => 10]);
        $teh = $this->makeProduct(['sku' => 'TH-001', 'name' => 'Teh Manis', 'stock' => 5]);

        $csv = "\xEF\xBB\xBFsku,nama,stok\nKP-001,Kopi Susu,18\nTH-001,Teh Manis,5\n";

        $this->actingAs($admin)->post(route('stock-adjustments.import'), [
            'file' => $this->csv($csv),
        ])->assertRedirect(route('stock-adjustments.index'))
            ->assertSessionHas('success', 'Impor stok selesai: 1 produk diperbarui, 1 tidak berubah.');

        $this->assertSame(18, $kopi->fresh()->stock);
        $this->assertSame(5, $teh->fresh()->stock);

        $this->assertSame(1, StockAdjustment::count());
        $adjustment = StockAdjustment::firstOrFail();
        $this->assertSame($kopi->id, $adjustment->product_id);
        $this->assertSame($admin->id, $adjustment->user_id);
        $this->assertSame(10, $adjustment->qty_before);
        $this->assertSame(8, $adjustment->qty_change);
        $this->assertSame(18, $adjustment->qty_after);
        $this->assertSame('import', $adjustment->reason);
        $this->assertSame('Impor stok massal (baris 2)', $adjustment->note);

        $this->actingAs($admin)->get(route('stock-adjustments.index'))
            ->assertOk()
            ->assertSee('Impor / Ekspor Stok Massal')
            ->assertSee('Impor massal');
    }

    public function test_import_can_reduce_stock_to_zero(): void
    {
        $admin = User::factory()->admin()->create();
        $kopi = $this->makeProduct(['stock' => 7]);

        $this->actingAs($admin)->post(route('stock-adjustments.import'), [
            'file' => $this->csv("sku,stok\nKP-001,0\n"),
        ])->assertSessionHas('success');

        $this->assertSame(0, $kopi->fresh()->stock);
        $this->assertSame(-7, StockAdjustment::firstOrFail()->qty_change);
    }

    public function test_import_rejects_unknown_sku_and_changes_nothing(): void
    {
        $admin = User::factory()->admin()->create();
        $kopi = $this->makeProduct(['stock' => 10]);

        $this->actingAs($admin)->post(route('stock-adjustments.import'), [
            'file' => $this->csv("sku,stok\nKP-001,20\nUNKNOWN-9,5\n"),
        ])->assertSessionHasErrors('file');

        $this->assertSame(10, $kopi->fresh()->stock);
        $this->assertSame(0, StockAdjustment::count());
    }

    public function test_import_rejects_invalid_stock_duplicate_sku_and_bad_header(): void
    {
        $admin = User::factory()->admin()->create();
        $kopi = $this->makeProduct(['stock' => 10]);

        // Negatif / bukan angka.
        $this->actingAs($admin)->post(route('stock-adjustments.import'), [
            'file' => $this->csv("sku,stok\nKP-001,-3\n"),
        ])->assertSessionHasErrors('file');

        $this->actingAs($admin)->post(route('stock-adjustments.import'), [
            'file' => $this->csv("sku,stok\nKP-001,abc\n"),
        ])->assertSessionHasErrors('file');

        // SKU duplikat di file.
        $this->actingAs($admin)->post(route('stock-adjustments.import'), [
            'file' => $this->csv("sku,stok\nKP-001,20\nKP-001,30\n"),
        ])->assertSessionHasErrors('file');

        // Header tanpa kolom stok.
        $this->actingAs($admin)->post(route('stock-adjustments.import'), [
            'file' => $this->csv("kode,nama\nKP-001,Kopi\n"),
        ])->assertSessionHasErrors('file');

        // File tanpa baris data.
        $this->actingAs($admin)->post(route('stock-adjustments.import'), [
            'file' => $this->csv("sku,stok\n"),
        ])->assertSessionHasErrors('file');

        $this->assertSame(10, $kopi->fresh()->stock);
        $this->assertSame(0, StockAdjustment::count());
    }

    public function test_import_requires_a_file(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('stock-adjustments.import'), [])
            ->assertSessionHasErrors('file');
    }

    public function test_kasir_cannot_export_or_import_stock(): void
    {
        $kasir = User::factory()->create();
        $kopi = $this->makeProduct(['stock' => 10]);

        $this->actingAs($kasir)->get(route('stock-adjustments.export'))->assertForbidden();

        $this->actingAs($kasir)->post(route('stock-adjustments.import'), [
            'file' => $this->csv("sku,stok\nKP-001,99\n"),
        ])->assertForbidden();

        $this->assertSame(10, $kopi->fresh()->stock);
        $this->assertSame(0, StockAdjustment::count());
    }
}
