<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
class Category extends Model {
    protected $fillable = ['name','slug','description','is_active'];
    protected $casts = ['is_active'=>'boolean'];
    protected static function booted(){ static::creating(fn($m)=> $m->slug = $m->slug ?: Str::slug($m->name)); static::updating(fn($m)=> $m->slug = Str::slug($m->name)); }
    public function products(): HasMany { return $this->hasMany(Product::class); }
}
