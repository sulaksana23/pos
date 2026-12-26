<?php

namespace App\Http\Requests\Table;

use App\Models\Branch;
use App\Models\DiningTable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validasi tambah & ubah meja.
 */
class TableRequest extends FormRequest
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
            'number' => ['required', 'string', 'max:20', Rule::unique('dining_tables', 'number')->where('branch_id', Branch::currentId())->ignore($this->table()?->id)],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:100'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    /**
     * Data meja siap simpan. Meja baru aktif bila checkbox tidak dikirim.
     *
     * @return array{number: string, capacity: ?int, is_active: bool}
     */
    public function tableData(): array
    {
        $validated = $this->validated();

        return [
            'number' => trim($validated['number']),
            'capacity' => $validated['capacity'] ?? null,
            'is_active' => $this->boolean('is_active', $this->table() === null),
        ];
    }

    private function table(): ?DiningTable
    {
        $table = $this->route('table');

        return $table instanceof DiningTable ? $table : null;
    }
}
