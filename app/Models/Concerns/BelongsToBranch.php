<?php

namespace App\Models\Concerns;

use App\Models\Branch;
use Illuminate\Database\Eloquent\Model;

/**
 * Data milik satu cabang: hanya terlihat dari cabang itu, dan data baru masuk ke cabang yang sedang dibuka.
 * Karena route model binding ikut terbatas, membuka data cabang lain menghasilkan 404.
 *
 * @property int $branch_id
 */
trait BelongsToBranch
{
    protected static function bootBelongsToBranch(): void
    {
        static::addGlobalScope(new BranchScope);

        static::creating(function (Model $model): void {
            if ($model->getAttribute('branch_id') === null) {
                $model->setAttribute('branch_id', Branch::currentId());
            }
        });
    }
}
