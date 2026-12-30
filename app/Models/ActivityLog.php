<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class ActivityLog extends Model
{
    public const UPDATED_AT = null;

    /**
     * Label aksi yang dicatat di audit log.
     *
     * @var array<string, string>
     */
    public const ACTIONS = [
        'transaction.void' => 'Void transaksi',
        'transaction.return' => 'Retur barang',
        'transaction.exchange' => 'Tukar barang',
        'transaction.discount' => 'Diskon manual',
        'transaction.offline_review' => 'Periksa penjualan offline',
        'open_bill.delete' => 'Hapus pesanan terbuka',
        'cash_closing.create' => 'Tutup kasir',
        'shift.close' => 'Tutup shift',
        'debt.payment' => 'Bayar kasbon',
        'product.price_change' => 'Ubah harga produk',
        'product.delete' => 'Hapus produk',
        'user.create' => 'Tambah pengguna',
        'user.update' => 'Ubah pengguna',
        'user.delete' => 'Hapus pengguna',
        'branch.create' => 'Tambah cabang',
        'branch.update' => 'Ubah cabang',
        'settings.update' => 'Ubah pengaturan',
        'stock_count.approve' => 'Setujui stok opname',
        'purchase.update' => 'Ubah pembelian',
        'purchase.cancel' => 'Batalkan pembelian',
        'purchase.close' => 'Tutup sisa PO',
        'purchase.return' => 'Retur ke supplier',
        'purchase.refund' => 'Uang kembali dari supplier',
        'balance.create' => 'Tambah isian neraca',
        'balance.delete' => 'Hapus isian neraca',
        'qris.unmatched' => 'QRIS tanpa pesanan',
        'backup.create' => 'Buat backup',
        'backup.download' => 'Unduh backup',
    ];

    protected $fillable = [
        'user_id',
        'action',
        'subject_type',
        'subject_id',
        'description',
        'properties',
        'ip_address',
    ];

    protected function casts(): array
    {
        return [
            'properties' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function actionLabel(): string
    {
        return self::ACTIONS[$this->action] ?? $this->action;
    }

    /**
     * Catat satu aktivitas sensitif oleh pengguna yang sedang login.
     *
     * @param  array<string, mixed>  $properties
     */
    public static function record(string $action, string $description, ?Model $subject = null, array $properties = []): self
    {
        return self::create([
            'user_id' => auth()->id(),
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'description' => $description,
            'properties' => $properties === [] ? null : $properties,
            'ip_address' => request()->ip(),
        ]);
    }
}
