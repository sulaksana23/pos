<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductPhoto;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ProductPhotoTest extends TestCase
{
    use RefreshDatabase;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    private const FORM = ['sku' => 'KP-1', 'name' => 'Kopi', 'price' => 10000, 'stock' => 5, 'is_active' => 1];

    /**
     * File sungguhan, karena file tiruan Laravel menebak jenisnya dari nama, bukan dari isinya.
     */
    private function upload(string $bytes): UploadedFile
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'foto');
        file_put_contents($path, $bytes);

        return new UploadedFile($path, 'foto.png', 'image/png', null, true);
    }

    public function test_photos_are_stored_shown_and_removed(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $photo = $this->upload((string) base64_decode(self::PNG));

        $this->post(route('products.store'), [...self::FORM, 'photo' => $photo])->assertSessionHasNoErrors();
        $product = Product::sole();
        $this->assertStringStartsWith("/product-photos/{$product->id}?v=", (string) $product->image);
        $this->get(route('kasir'))->assertOk()->assertSee('product-photos', false);

        // Menyimpan tanpa memilih file tidak menghapus fotonya.
        $this->put(route('products.update', $product), self::FORM)->assertSessionHasNoErrors();
        $this->assertNotNull($product->fresh()->image);

        auth()->logout();
        $response = $this->get((string) $product->image)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertSame(self::PNG, base64_encode((string) $response->getContent()));

        $this->actingAs(User::factory()->admin()->create());
        $this->put(route('products.update', $product), [...self::FORM, 'remove_photo' => 1])->assertSessionHasNoErrors();
        $this->assertNull($product->fresh()->image);
        $this->assertSame(0, ProductPhoto::count());
        $this->get("/product-photos/{$product->id}")->assertNotFound();
    }

    public function test_only_images_are_accepted(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $svg = $this->upload('<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');

        $this->post(route('products.store'), [...self::FORM, 'photo' => $svg])->assertSessionHasErrors('photo');
        $this->assertSame(0, Product::count());
    }
}
