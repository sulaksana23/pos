<?php

namespace App\Http\Controllers;

use App\Models\ProductPhoto;
use Illuminate\Http\Response;

class ProductPhotoController extends Controller
{
    /**
     * Foto produk, juga untuk halaman pesan lewat QR. Alamatnya berganti setiap foto diganti.
     */
    public function __invoke(int $product): Response
    {
        $photo = ProductPhoto::query()->where('product_id', $product)->firstOrFail();

        return response((string) base64_decode($photo->data), 200, [
            'Content-Type' => $photo->mime,
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
