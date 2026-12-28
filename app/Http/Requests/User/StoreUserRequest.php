<?php

namespace App\Http\Requests\User;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validasi tambah pengguna.
 */
class StoreUserRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'role' => ['required', Rule::in(array_keys($this->user()->assignableRoles()))],
            'active' => ['nullable', 'boolean'],
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('is_active', true)],
            'commission_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'monthly_target' => ['nullable', 'integer', 'min:0', 'max:1000000000000'],
        ];
    }

    /**
     * Status aktif pengguna; bila checkbox tidak dikirim sama sekali, pengguna dianggap aktif.
     */
    public function isActive(): bool
    {
        return $this->has('active') ? $this->boolean('active') : true;
    }
}
