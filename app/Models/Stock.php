<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class Stock extends Model {
    protected $fillable = ['warehouse_id','product_id','quantity','reserved_qty'];
    public function warehouse(): BelongsTo { return $this->belongsTo(Warehouse::class); }
    public function product(): BelongsTo { return $this->belongsTo(Product::class); }
    public function getAvailableAttribute(){ return $this->quantity - $this->reserved_qty; }
}
