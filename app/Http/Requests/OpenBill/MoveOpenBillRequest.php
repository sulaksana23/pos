<?php

namespace App\Http\Requests\OpenBill;

use App\Models\Branch;
use App\Models\DiningTable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validasi pindah meja pesanan terbuka.
 */
class MoveOpenBillRequest extends FormRequest
{
    /**
     * Otorisasi ditangani middleware `auth` di route.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $tablesConfigured = DiningTable::query()->exists();

        return [
            'table_number' => $tablesConfigured
                ? ['required', 'string', 'max:20', Rule::exists('dining_tables', 'number')->where('branch_id', Branch::currentId())->where('is_active', true)]
                : ['required', 'string', 'max:20'],
        ];
    }
}
