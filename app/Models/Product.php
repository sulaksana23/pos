<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
class Product extends Model {
    protected $fillable = ['category_id','sku','barcode','name','description','unit','cost_price','sell_price','stock_alert','is_active','image'];
    protected $casts = ['cost_price'=>'decimal:2','sell_price'=>'decimal:2','is_active'=>'boolean'];
    public function category(): BelongsTo { return $this->belongsTo(Category::class); }
    public function stocks(): HasMany { return $this->hasMany(Stock::class); }
    public function saleItems(): HasMany { return $this->hasMany(SaleItem::class); }
    public function purchaseItems(): HasMany { return $this->hasMany(PurchaseItem::class); }
    public function movements(): HasMany { return $this->hasMany(StockMovement::class); }
    public function totalStock(): int { return $this->stocks()->sum('quantity'); }
}
