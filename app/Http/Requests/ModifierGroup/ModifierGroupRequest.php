<?php

namespace App\Http\Requests\ModifierGroup;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Validasi tambah & ubah grup varian/tambahan beserta opsinya.
 */
class ModifierGroupRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:64'],
            'is_multiple' => ['nullable', 'boolean'],
            'is_required' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'options' => ['required', 'array', 'min:1', 'max:50'],
            'options.*.id' => ['nullable', 'integer'],
            'options.*.name' => ['required', 'string', 'max:64'],
            'options.*.price' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'options.*.is_active' => ['nullable', 'boolean'],
            'product_ids' => ['nullable', 'array'],
            'product_ids.*' => ['integer', 'exists:products,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'options.required' => 'Tambahkan minimal satu opsi.',
            'options.*.name.required' => 'Nama opsi wajib diisi.',
        ];
    }

    /**
     * Nama opsi dalam satu grup harus unik (tanpa membedakan huruf besar/kecil).
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $names = collect($validator->validated()['options'])->map(fn (array $option) => mb_strtolower(trim($option['name'])));

                if ($names->duplicates()->isNotEmpty()) {
                    $validator->errors()->add('options', 'Nama opsi dalam satu grup tidak boleh sama.');
                }
            },
        ];
    }

    /**
     * Atribut grup siap simpan.
     *
     * @return array{name: string, is_multiple: bool, is_required: bool, is_active: bool}
     */
    public function groupAttributes(): array
    {
        return [
            'name' => trim($this->validated('name')),
            'is_multiple' => $this->boolean('is_multiple'),
            'is_required' => $this->boolean('is_required'),
            'is_active' => $this->boolean('is_active'),
        ];
    }
}
