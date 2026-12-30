<?php

namespace Tests\Feature;

use App\Http\Middleware\UseBranch;
use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\Category;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProductImportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->superadmin()->create();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function product(array $attributes = []): Product
    {
        return Product::create(['sku' => 'KP-001', 'name' => 'Kopi', 'barcode' => '111', 'price' => 15000, 'cost' => 8000, 'stock' => 7, 'stock_alert' => 3, ...$attributes]);
    }

    private function import(string $content, string $route = 'products.import.store'): TestResponse
    {
        return $this->actingAs($this->admin)->post(route($route), ['file' => UploadedFile::fake()->createWithContent('produk.csv', $content)]);
    }

    public function test_a_spreadsheet_adds_new_products_and_updates_known_ones(): void
    {
        $coffee = $this->product();

        $this->import("\xEF\xBB\xBFSKU;Nama;Kategori;Barcode;Harga Jual;Harga_Beli;Grosir_Min;Harga_Grosir;Stok\r\n"
            ."KP-001;;Minuman;;Rp 18.000;;;;99\r\n;;;;;;;;\r\n"
            ."GL-001;\"Gula; 1 kg\";Sembako;222;17000;15.500;10;16.000;1.200\r\n")
            ->assertRedirect(route('products.index'))
            ->assertSessionHas('success', 'Impor selesai: 1 produk baru, 1 diperbarui.');

        $coffee->refresh();
        $this->assertSame(['Kopi', '111', 18000, 8000, 7], [$coffee->name, $coffee->barcode, $coffee->price, $coffee->cost, $coffee->stock]);
        $this->assertSame(1, ActivityLog::where('action', 'product.price_change')->count());

        $sugar = Product::where('sku', 'GL-001')->firstOrFail();
        $this->assertSame(
            ['Gula; 1 kg', 17000, 15500, 10, 16000, 1200, 5, true],
            [$sugar->name, $sugar->price, $sugar->cost, $sugar->wholesale_min_qty, $sugar->wholesale_price, $sugar->stock, $sugar->stock_alert, $sugar->is_active],
        );
        $this->assertSame(2, Category::count());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function badRows(): array
    {
        return [
            'tanpa harga' => ['B,Beras,,,,'],
            'tanpa nama' => ['B,,1000,,,'],
            'harga pecahan' => ['B,Beras,12.50,,,'],
            'harga negatif' => ['B,Beras,-5,,,'],
            'tanpa sku' => [',Beras,1000,,,'],
            'sku dobel' => ['A,Dobel,1000,,,'],
            'barcode dipakai' => ['B,Beras,1000,111,,'],
            'barcode rusak' => ['B,Beras,1000,"8,99E+12",,'],
            'grosir setengah' => ['B,Beras,1000,,10,'],
            'grosir mahal' => ['B,Beras,1000,,10,1000'],
        ];
    }

    #[DataProvider('badRows')]
    public function test_one_bad_row_leaves_the_catalogue_untouched(string $row): void
    {
        $this->product();

        $this->import("sku,nama,harga_jual,barcode,grosir_min,harga_grosir\nA,Aman,1000,,,\n{$row}\n")->assertSessionHasErrors('file');
        $this->assertSame(1, Product::count());
    }

    public function test_files_without_products_are_refused(): void
    {
        foreach (["\n", "nama,harga_jual\nBeras,1000\n", "sku,nama\n"] as $content) {
            $this->import($content)->assertSessionHasErrors('file');
        }

        $this->assertSame(0, Product::count());
    }

    public function test_the_exported_file_can_be_imported_again(): void
    {
        $product = $this->product(['name' => 'Gula "Bali"; 1 kg', 'barcode' => null]);
        $content = $this->actingAs($this->admin)->get(route('products.export'))->assertOk()->streamedContent();

        $this->assertStringContainsString('KP-001;"Gula ""Bali""; 1 kg";;;15000;8000;;;7;3', $content);
        $this->import($content)->assertRedirect(route('products.index'));
        $this->assertSame('Gula "Bali"; 1 kg', $product->refresh()->name);
        $this->assertSame(0, ActivityLog::count());
    }

    public function test_imported_stock_belongs_to_the_open_branch(): void
    {
        $ubud = Branch::factory()->create();
        $this->withSession([UseBranch::CHOSEN => $ubud->id])->import("sku,nama,harga_jual,stok\n123,Kopi,1000,6\n")->assertRedirect(route('products.index'));

        $this->assertSame([$ubud->id, 6], [BranchStock::firstOrFail()->branch_id, (int) BranchStock::firstOrFail()->qty]);
    }

    public function test_only_admins_import_and_export_products(): void
    {
        $this->actingAs($this->admin)->get(route('products.import'))->assertOk()->assertSee('harga_jual');
        $this->actingAs(User::factory()->create());

        $this->get(route('products.import'))->assertForbidden();
        $this->get(route('products.export'))->assertForbidden();
        $this->post(route('products.import.store'))->assertForbidden();
    }

    public function test_stock_files_saved_by_indonesian_excel_are_read(): void
    {
        $product = $this->product();

        $this->import("sku;nama;stok\r\nKP-001;Caf\xE9;9\r\n", 'stock-adjustments.import')->assertRedirect(route('stock-adjustments.index'));
        $this->assertSame(9, $product->refresh()->stock);
    }

    public function test_new_shops_see_what_is_left_to_set_up(): void
    {
        $this->actingAs($this->admin)->get(route('dashboard'))->assertSee('Langkah awal')
            ->assertViewHas('setup', ['store' => false, 'products' => false, 'cashier' => false]);

        Setting::set('store_name', 'Warung Bayu');
        $product = $this->product();
        $kasir = User::factory()->create();
        $this->get(route('dashboard'))->assertViewHas('setup', ['store' => true, 'products' => true, 'cashier' => true]);

        $this->actingAs($kasir)->get(route('dashboard'))->assertRedirect(route('kasir'));
        $this->postJson(route('kasir.store'), ['items' => [['product_id' => $product->id, 'qty' => 1]], 'cash' => 15000, 'payment_method' => 'cash'])->assertOk();
        $this->actingAs($this->admin)->get(route('dashboard'))->assertDontSee('Langkah awal');
    }

    public function test_a_dash_clears_optional_columns_of_a_known_product(): void
    {
        $coffee = $this->product(['category' => 'Minuman', 'wholesale_min_qty' => 10, 'wholesale_price' => 14000]);

        $this->import("SKU,Nama,Kategori,Barcode,Harga Jual,Grosir_Min,Harga_Grosir\nKP-001,,-,-,,-,-\n")->assertSessionHas('success');
        $coffee->refresh();
        $this->assertSame([null, null, null, null], [$coffee->category, $coffee->barcode, $coffee->wholesale_min_qty, $coffee->wholesale_price]);
        $this->assertSame(['Kopi', 15000], [$coffee->name, $coffee->price]);
        $this->assertSame(0, Category::where('name', '-')->count());

        $this->import("SKU,Nama,Harga Jual\nKP-001,,-\n")->assertSessionHasErrors('file');
        $this->assertSame(15000, $coffee->refresh()->price);
    }
}
