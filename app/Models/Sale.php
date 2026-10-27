<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
class Sale extends Model {
    protected $fillable = ['invoice_no','barcode','warehouse_id','customer_id','user_id','subtotal','total','discount','tax','paid_amount','change_amount','payment_method','status','sold_at','notes'];
    protected $casts = ['subtotal'=>'decimal:2','total'=>'decimal:2','discount'=>'decimal:2','tax'=>'decimal:2','paid_amount'=>'decimal:2','change_amount'=>'decimal:2','sold_at'=>'datetime'];
    public function warehouse(): BelongsTo { return $this->belongsTo(Warehouse::class); }
    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function cashier(): BelongsTo { return $this->belongsTo(User::class, 'user_id'); }
    public function items(): HasMany { return $this->hasMany(SaleItem::class); }
    public function getIsPaidAttribute(): bool { return $this->status === 'paid'; }
}
