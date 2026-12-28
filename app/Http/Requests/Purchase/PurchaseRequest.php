<?php

namespace App\Http\Requests\Purchase;

use App\Models\Purchase;
use App\Models\Supplier;
use App\Support\StoreClock;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Validasi buat dan ubah PO. Setelah ada barang yang datang, hanya tanggal batas dan catatannya yang boleh berubah.
 */
class PurchaseRequest extends FormRequest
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
        $purchase = $this->purchase();
        $orderedAt = $this->itemsLocked() ? $purchase->ordered_at->toDateString() : 'ordered_at';
        $dates = [
            'due_date' => ['nullable', 'date', 'after_or_equal:'.$orderedAt],
            'not_after' => ['nullable', 'date', 'after_or_equal:'.$orderedAt],
            'note' => ['nullable', 'string', 'max:255'],
        ];

        if ($this->itemsLocked()) {
            return $dates;
        }

        return [
            ...$dates,
            // PO tetap boleh memakai suppliernya sekarang walau supplier itu sudah dinonaktifkan.
            'supplier_id' => ['required', 'integer', Rule::exists('suppliers', 'id')->where(
                fn ($query) => $query->where('is_active', true)
                    ->when($purchase, fn ($query) => $query->orWhere('id', $purchase->supplier_id))
            )],
            'ordered_at' => ['required', 'date', 'before_or_equal:'.StoreClock::today()->toDateString()],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id', 'distinct'],
            'items.*.unit_id' => ['nullable', 'integer'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:1000000'],
            'items.*.cost' => ['required', 'integer', 'min:0', 'max:100000000'],
            'items.*.expires_at' => ['nullable', 'date'],
            'receive_now' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'items.required' => 'Tambahkan minimal satu barang.',
            'items.*.product_id.distinct' => 'Produk yang sama tidak boleh dimasukkan dua kali.',
            'due_date.after_or_equal' => 'Jatuh tempo tidak boleh sebelum tanggal pesan.',
            'not_after.after_or_equal' => 'Batas terima tidak boleh sebelum tanggal pesan.',
        ];
    }

    public function itemsLocked(): bool
    {
        return $this->purchase()?->status === Purchase::STATUS_PARTIALLY_RECEIVED;
    }

    /**
     * Kolom PO siap simpan. Jatuh tempo yang kosong diisi dari tempo supplier.
     *
     * @return array<string, mixed>
     */
    public function purchaseData(): array
    {
        $validated = $this->validated();
        $data = [
            'due_date' => $validated['due_date'] ?? null,
            'not_after' => $validated['not_after'] ?? null,
            'note' => filled($validated['note'] ?? null) ? trim($validated['note']) : null,
        ];

        if ($this->itemsLocked()) {
            return $data;
        }

        $terms = (int) Supplier::query()->whereKey($validated['supplier_id'])->value('payment_terms');

        if ($data['due_date'] === null && $terms > 0) {
            $data['due_date'] = Carbon::parse($validated['ordered_at'])->addDays($terms)->toDateString();
        }

        return [
            ...$data,
            'supplier_id' => (int) $validated['supplier_id'],
            'ordered_at' => $validated['ordered_at'],
        ];
    }

    private function purchase(): ?Purchase
    {
        $purchase = $this->route('purchase');

        return $purchase instanceof Purchase ? $purchase : null;
    }
}
