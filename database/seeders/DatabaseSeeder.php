<?php
namespace Database\Seeders;
use Illuminate\Database\Seeder;
use App\Models\{Category, Product, Warehouse, Stock, Supplier, Customer, User};
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Admin already exists admin@example.com, ensure test user
        User::firstOrCreate(['email'=>'test@example.com'], ['name'=>'Test User','password'=>bcrypt('password')]);

        $warehouses = [
            ['code'=>'WH-001','name'=>'Gudang Pusat','address'=>'Jl. Merdeka No 1 Jakarta','phone'=>'021-1111'],
            ['code'=>'WH-002','name'=>'Gudang Cabang Surabaya','address'=>'Jl. Pahlawan No 10 Surabaya','phone'=>'031-2222'],
        ];
        foreach($warehouses as $w) Warehouse::firstOrCreate(['code'=>$w['code']], $w);

        $categories = [
            ['name'=>'Makanan','description'=>'Bahan makanan'],
            ['name'=>'Minuman','description'=>'Minuman botol & kaleng'],
            ['name'=>'Elektronik','description'=>'Gadget & aksesoris'],
            ['name'=>'ATK','description'=>'Alat tulis kantor'],
        ];
        foreach($categories as $c){
            Category::firstOrCreate(['slug'=>Str::slug($c['name'])], ['name'=>$c['name'],'description'=>$c['description']]);
        }

        Supplier::firstOrCreate(['code'=>'SUP-001'], ['name'=>'PT Sumber Makmur','phone'=>'021-3333','email'=>'sales@sumbermakmur.co.id','address'=>'Jakarta']);
        Supplier::firstOrCreate(['code'=>'SUP-002'], ['name'=>'CV Berkah Jaya','phone'=>'031-4444','email'=>'info@berkahjaya.id','address'=>'Surabaya']);

        Customer::firstOrCreate(['code'=>'CUST-001'], ['name'=>'Toko Sejahtera','phone'=>'0812-0001','type'=>'wholesale']);
        Customer::firstOrCreate(['code'=>'CUST-WALKIN'], ['name'=>'Walk-in Customer','phone'=>'-','type'=>'retail']);
        Customer::firstOrCreate(['code'=>'CUST-002'], ['name'=>'Budi Santoso (Member)','phone'=>'0812-0002','type'=>'member']);

        $catMakanan = Category::where('slug','makanan')->first();
        $catMinuman = Category::where('slug','minuman')->first();
        $catElektronik = Category::where('slug','elektronik')->first();

        $products = [
            ['sku'=>'SKU-001','name'=>'Beras Premium 5kg','category_id'=>$catMakanan->id,'unit'=>'pcs','cost_price'=>55000,'sell_price'=>65000,'barcode'=>'899000000001'],
            ['sku'=>'SKU-002','name'=>'Minyak Goreng 2L','category_id'=>$catMakanan->id,'unit'=>'pcs','cost_price'=>28000,'sell_price'=>32000,'barcode'=>'899000000002'],
            ['sku'=>'SKU-003','name'=>'Air Mineral 600ml','category_id'=>$catMinuman->id,'unit'=>'pcs','cost_price'=>2500,'sell_price'=>4000,'barcode'=>'899000000003'],
            ['sku'=>'SKU-004','name'=>'Kabel USB-C 1m','category_id'=>$catElektronik->id,'unit'=>'pcs','cost_price'=>25000,'sell_price'=>40000,'barcode'=>'899000000004'],
            ['sku'=>'SKU-005','name'=>'Buku Tulis A5','category_id'=>Category::where('slug','atk')->first()->id,'unit'=>'pcs','cost_price'=>5000,'sell_price'=>8000,'barcode'=>'899000000005'],
        ];
        foreach($products as $p){
            $prod = Product::firstOrCreate(['sku'=>$p['sku']], $p);
            foreach(Warehouse::all() as $wh){
                Stock::firstOrCreate(['warehouse_id'=>$wh->id,'product_id'=>$prod->id], ['quantity'=> rand(50,150), 'reserved_qty'=>0]);
            }
        }
    }
}
