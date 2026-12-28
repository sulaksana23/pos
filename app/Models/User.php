<?php

namespace App\Models;

use App\Models\Concerns\BranchScope;
use Database\Factories\UserFactory;
// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * @property int $branch_id
 */
#[Fillable(['name', 'email', 'password', 'role', 'active', 'branch_id', 'commission_bps', 'monthly_target'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Pemilik toko: membuka semua cabang dan mengaturnya.
     */
    public const ROLE_SUPERADMIN = 'superadmin';

    public const ROLE_ADMIN = 'admin';

    public const ROLE_KASIR = 'kasir';

    public const ROLES = [
        self::ROLE_SUPERADMIN => 'Superadmin',
        self::ROLE_ADMIN => 'Admin',
        self::ROLE_KASIR => 'Kasir',
    ];

    protected $attributes = ['branch_id' => Branch::MAIN];

    /**
     * Apakah pengguna boleh mengelola cabangnya (admin atau superadmin)?
     */
    public function isAdmin(): bool
    {
        return in_array($this->role, [self::ROLE_ADMIN, self::ROLE_SUPERADMIN], true);
    }

    public function isSuperadmin(): bool
    {
        return $this->role === self::ROLE_SUPERADMIN;
    }

    public function roleLabel(): string
    {
        return self::ROLES[$this->role] ?? ucfirst($this->role);
    }

    /**
     * Peran yang boleh diberikan pengguna ini; superadmin hanya dibuat oleh superadmin.
     *
     * @return array<string, string>
     */
    public function assignableRoles(): array
    {
        return $this->isSuperadmin() ? self::ROLES : array_diff_key(self::ROLES, [self::ROLE_SUPERADMIN => true]);
    }

    /**
     * @return HasMany<Transaction, $this>
     */
    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class)->withoutGlobalScope(BranchScope::class);
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Apakah akun pengguna masih aktif?
     */
    public function isActive(): bool
    {
        return (bool) $this->active;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'active' => 'boolean',
            'commission_bps' => 'integer',
            'monthly_target' => 'integer',
        ];
    }
}
