<?php

namespace App\Http\Requests\Auth;

use App\Http\Controllers\Auth\RegisterController;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Validasi pendaftaran akun publik.
 */
class RegisterRequest extends FormRequest
{
    /**
     * Pendaftaran hanya diterima selama registrasi publik masih dibuka.
     */
    public function authorize(): bool
    {
        return RegisterController::isRegistrationOpen();
    }

    /**
     * Registrasi yang ditutup dibalas 404, bukan 403, agar halamannya tampak tidak ada.
     */
    protected function failedAuthorization(): void
    {
        throw new NotFoundHttpException;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:users'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ];
    }
}
