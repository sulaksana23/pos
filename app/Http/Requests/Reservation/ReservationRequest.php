<?php

namespace App\Http\Requests\Reservation;

use App\Models\Branch;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validasi catat & ubah reservasi meja.
 */
class ReservationRequest extends FormRequest
{
    /**
     * Reservasi boleh dikelola semua pengguna yang sudah login.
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
        return [
            'dining_table_id' => [
                'required',
                'integer',
                Rule::exists('dining_tables', 'id')->where('branch_id', Branch::currentId())->where('is_active', true),
            ],
            'customer_name' => ['required', 'string', 'max:100'],
            'customer_phone' => ['nullable', 'string', 'max:30'],
            'party_size' => ['required', 'integer', 'min:1', 'max:100'],
            'reserved_date' => ['required', 'date_format:Y-m-d'],
            'reserved_time' => ['required', 'date_format:H:i'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['dining_table_id.exists' => 'Meja yang dipilih tidak ditemukan atau sudah tidak aktif.'];
    }
}
