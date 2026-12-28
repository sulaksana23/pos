<?php

namespace App\Http\Requests\Kasir;

use App\Http\Requests\Concerns\MergesCartLines;
use App\Models\Branch;
use App\Models\DiningTable;
use App\Models\Transaction;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Validasi checkout penjualan dari layar kasir.
 */
class StoreSaleRequest extends FormRequest
{
    use MergesCartLines;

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
        $sending = [
            'client_id' => ['nullable', 'string', 'alpha_dash', 'max:64'],
            'expected_total' => ['nullable', 'integer', 'min:0'],
            // Pengguna dan cabang saat kasir dibuka; penjualan tidak boleh masuk ke cabang lain.
            'session_key' => ['nullable', Rule::in([self::sessionKey((int) $this->user()->id)])],
        ];

        // Sudah tersimpan: pesanan dan stoknya boleh jadi sudah berubah karena penjualan ini sendiri.
        if ($this->savedSale() !== null) {
            return $sending;
        }

        $choices = array_keys(Transaction::SALE_CHOICES);

        $tablesConfigured = DiningTable::query()->exists();

        return [
            ...$sending,
            'sold_at' => ['nullable', 'date'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:999'],
            'items.*.discount' => ['nullable', 'integer', 'min:0'],
            'items.*.note' => ['nullable', 'string', 'max:255'],
            'items.*.modifier_ids' => ['nullable', 'array', 'max:20'],
            'items.*.modifier_ids.*' => ['integer'],
            'items.*.unit_id' => ['nullable', 'integer'],
            'cash' => ['nullable', 'integer', 'min:0', 'required_without:payments'],
            'payments' => ['nullable', 'array', 'min:1', 'required_without:cash'],
            'payments.*.method' => ['required', 'string', Rule::in($choices)],
            'payments.*.amount' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'payments.*.qris_charge_id' => ['nullable', 'integer'],
            'discount' => ['nullable', 'integer', 'min:0'],
            'tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'payment_method' => ['nullable', Rule::in($choices)],
            'order_type' => ['nullable', Rule::in(array_keys(Transaction::ORDER_TYPES))],
            'table_number' => $tablesConfigured
                ? ['nullable', Rule::exists('dining_tables', 'number')->where('branch_id', Branch::currentId())]
                : ['nullable', 'string', 'max:20'],
            'customer_name' => ['nullable', 'string', 'max:100'],
            'order_note' => ['nullable', 'string', 'max:255'],
            'open_bill_id' => ['nullable', 'integer', Rule::exists('open_bills', 'id')->where('branch_id', Branch::currentId())],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'redeem_points' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'voucher_code' => ['nullable', 'string', 'max:32'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'open_bill_id.exists' => 'Pesanan ini sudah dibayar atau dihapus. Muat ulang halaman kasir.',
            'session_key.in' => 'Pengguna atau cabang yang dibuka sudah berganti. Muat ulang halaman kasir.',
        ];
    }

    /**
     * Penjualan yang sudah tersimpan dari pengiriman sebelumnya.
     */
    public function savedSale(): ?Transaction
    {
        $clientId = $this->input('client_id');

        return is_string($clientId) && $clientId !== ''
            ? Transaction::query()->where('client_id', $clientId)->with(['items', 'payments'])->first()
            : null;
    }

    /**
     * Waktu jual dari perangkat yang sedang offline, dibatasi tujuh hari ke belakang.
     */
    public function soldAt(): ?Carbon
    {
        $soldAt = $this->validated('sold_at');

        return $soldAt === null ? null : Carbon::parse($soldAt)->utc()->min(now())->max(now()->subDays(7));
    }

    public static function sessionKey(int $userId): string
    {
        return $userId.'-'.Branch::currentId();
    }
}
