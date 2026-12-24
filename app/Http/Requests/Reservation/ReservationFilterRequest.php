<?php

namespace App\Http\Requests\Reservation;

use App\Models\TableReservation;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validasi filter tanggal & status daftar reservasi.
 */
class ReservationFilterRequest extends FormRequest
{
    /**
     * Daftar reservasi terbuka untuk semua pengguna yang sudah login.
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
            'date' => ['nullable', 'date_format:Y-m-d'],
            'status' => ['nullable', Rule::in(array_keys(TableReservation::STATUSES))],
        ];
    }
}
