<?php

namespace App\Http\Requests\Expense;

use App\Models\Expense;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Validasi tambah & ubah beban operasional.
 */
class ExpenseRequest extends FormRequest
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
            'date' => ['required', 'date'],
            'category' => ['required', Rule::in(array_keys(Expense::CATEGORIES))],
            'description' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'payment_method' => ['nullable', Rule::in(array_keys(Expense::PAYMENT_METHODS))],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * Data beban siap simpan dengan nilai default.
     *
     * @return array{date: string, category: string, description: string, amount: int, payment_method: string, note: ?string}
     */
    public function expenseData(): array
    {
        $validated = $this->validated();

        return [
            'date' => Carbon::parse($validated['date'])->toDateString(),
            'category' => $validated['category'],
            'description' => trim($validated['description']),
            'amount' => (int) $validated['amount'],
            'payment_method' => $validated['payment_method'] ?? 'cash',
            'note' => filled($validated['note'] ?? null) ? trim($validated['note']) : null,
        ];
    }
}
