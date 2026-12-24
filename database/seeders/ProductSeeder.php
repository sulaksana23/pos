<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\ModifierGroup;
use App\Models\Product;
use Illuminate\Database\Seeder;

class ProductSeeder extends Seeder
{
    /**
     * Isi katalog produk contoh untuk toko.
     */
    public function run(): void
    {
        $products = [
            ['sku' => 'KP-001', 'name' => 'Kopi Susu Gula Aren', 'category' => 'Minuman', 'price' => 18000, 'cost' => 9000, 'stock' => 40, 'stock_alert' => 10],
            ['sku' => 'KP-002', 'name' => 'Americano', 'category' => 'Minuman', 'price' => 15000, 'cost' => 6000, 'stock' => 35, 'stock_alert' => 10],
            ['sku' => 'KP-003', 'name' => 'Matcha Latte', 'category' => 'Minuman', 'price' => 22000, 'cost' => 11000, 'stock' => 25, 'stock_alert' => 8],
            ['sku' => 'MK-001', 'name' => 'Croissant Butter', 'category' => 'Makanan', 'price' => 20000, 'cost' => 10000, 'stock' => 18, 'stock_alert' => 5],
            ['sku' => 'MK-002', 'name' => 'Roti Bakar Cokelat', 'category' => 'Makanan', 'price' => 16000, 'cost' => 7000, 'stock' => 22, 'stock_alert' => 5],
            ['sku' => 'MK-003', 'name' => 'Kentang Goreng', 'category' => 'Makanan', 'price' => 17000, 'cost' => 8000, 'stock' => 30, 'stock_alert' => 8],
            ['sku' => 'AT-001', 'name' => 'Air Mineral 600ml', 'category' => 'Minuman', 'price' => 5000, 'cost' => 2500, 'stock' => 60, 'stock_alert' => 15],
            ['sku' => 'SN-001', 'name' => 'Keripik Singkong', 'category' => 'Camilan', 'price' => 12000, 'cost' => 6000, 'stock' => 4, 'stock_alert' => 5],
        ];

        foreach (collect($products)->pluck('category')->unique() as $categoryName) {
            Category::firstOrCreate(['name' => $categoryName]);
        }

        foreach ($products as $product) {
            Product::updateOrCreate(['sku' => $product['sku']], $product);
        }

        $this->seedModifierGroups();
    }

    /**
     * Contoh varian & tambahan untuk menu minuman dan makanan.
     */
    private function seedModifierGroups(): void
    {
        $groups = [
            ['name' => 'Ukuran', 'is_multiple' => false, 'is_required' => true, 'skus' => ['KP-001', 'KP-002', 'KP-003'], 'options' => [['Regular', 0], ['Large', 5000]]],
            ['name' => 'Gula', 'is_multiple' => false, 'is_required' => false, 'skus' => ['KP-001', 'KP-003'], 'options' => [['Normal', 0], ['Less Sugar', 0], ['Tanpa Gula', 0]]],
            ['name' => 'Tambahan Kopi', 'is_multiple' => true, 'is_required' => false, 'skus' => ['KP-001', 'KP-002'], 'options' => [['Extra Shot', 6000], ['Oat Milk', 7000]]],
            ['name' => 'Topping', 'is_multiple' => true, 'is_required' => false, 'skus' => ['MK-002', 'MK-003'], 'options' => [['Keju', 4000], ['Saus Sambal', 0]]],
        ];

        foreach ($groups as $data) {
            $group = ModifierGroup::updateOrCreate(
                ['name' => $data['name']],
                ['is_multiple' => $data['is_multiple'], 'is_required' => $data['is_required'], 'is_active' => true],
            );

            foreach ($data['options'] as $index => [$name, $price]) {
                $group->modifiers()->updateOrCreate(['name' => $name], ['price' => $price, 'sort_order' => $index, 'is_active' => true]);
            }

            $group->products()->syncWithoutDetaching(Product::whereIn('sku', $data['skus'])->pluck('id'));
        }
    }
}
