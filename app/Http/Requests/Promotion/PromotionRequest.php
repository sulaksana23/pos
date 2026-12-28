<?php

namespace App\Http\Requests\Promotion;

use App\Models\Promotion;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validasi tambah & ubah promo otomatis.
 */
class PromotionRequest extends FormRequest
{
    /**
     * Otorisasi ditangani middleware `admin` di route.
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
            'name' => ['required', 'string', 'max:100'],
            'kind' => ['required', Rule::in(array_keys(Promotion::KINDS))],
            'product_id' => ['nullable', 'integer', 'exists:products,id'],
            'category' => ['nullable', 'string', 'max:64'],
            'buy_qty' => ['nullable', 'required_if:kind,free_items', 'integer', 'min:1', 'max:999'],
            'free_qty' => ['nullable', 'required_if:kind,free_items', 'integer', 'min:1', 'max:999'],
            'percent' => ['nullable', 'required_if:kind,percent', 'integer', 'min:1', 'max:100'],
            'starts_on' => ['nullable', 'date'],
            'ends_on' => ['nullable', 'date', Rule::when($this->filled('starts_on'), 'after_or_equal:starts_on')],
            'start_time' => ['nullable', 'required_with:end_time', 'date_format:H:i'],
            'end_time' => ['nullable', 'required_with:start_time', 'date_format:H:i'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'buy_qty.required_if' => 'Isi jumlah beli dan jumlah gratis.',
            'free_qty.required_if' => 'Isi jumlah beli dan jumlah gratis.',
            'percent.required_if' => 'Isi besar diskon dalam persen.',
            'ends_on.after_or_equal' => 'Tanggal selesai harus setelah tanggal mulai.',
            'start_time.required_with' => 'Isi jam mulai dan jam selesai, atau kosongkan keduanya.',
            'end_time.required_with' => 'Isi jam mulai dan jam selesai, atau kosongkan keduanya.',
            '*.date_format' => 'Jam harus berformat HH:MM, misalnya 15:00.',
        ];
    }

    /**
     * Data siap simpan; isian yang tidak dipakai jenis promo ini dikosongkan. Promo baru langsung aktif.
     *
     * @return array<string, mixed>
     */
    public function promotionData(): array
    {
        $validated = $this->validated();
        $free = $validated['kind'] === Promotion::FREE_ITEMS;
        $productId = $validated['product_id'] ?? null;

        return [
            'name' => trim($validated['name']),
            'kind' => $validated['kind'],
            'product_id' => $productId,
            'category' => $productId === null ? ($validated['category'] ?? null) : null,
            'buy_qty' => $free ? (int) $validated['buy_qty'] : 0,
            'free_qty' => $free ? (int) $validated['free_qty'] : 0,
            'percent' => $free ? 0 : (int) $validated['percent'],
            'starts_on' => $validated['starts_on'] ?? null,
            'ends_on' => $validated['ends_on'] ?? null,
            'start_time' => $validated['start_time'] ?? null,
            'end_time' => $validated['end_time'] ?? null,
            'is_active' => $this->boolean('is_active', $this->route('promotion') === null),
        ];
    }
}
