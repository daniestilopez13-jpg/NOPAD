<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Formato de los campos del formulario de inicio de sesión.
 *
 * Solo revisa que lleguen y tengan forma válida. Si el email y la contraseña
 * son correctos, o si la cuenta está activa, lo decide LoginService.
 */
class LoginRequest extends FormRequest
{
    /**
     * Cualquier visitante sin sesión puede intentar entrar
     * (la ruta ya está protegida con guest:ciudadano).
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Reglas de formato de cada campo. Si alguna falla, Laravel vuelve al
     * formulario con los errores y el controller no llega a ejecutarse.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email_ciudadano' => ['required', 'string', 'email', 'max:120'],
            'contrasena_ciudadano' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * Mensajes de error en español que ve el usuario (campo.regla => texto).
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email_ciudadano.required' => 'Escribe tu email.',
            'email_ciudadano.email' => 'Escribe un email válido.',
            'email_ciudadano.max' => 'El email no puede tener más de :max caracteres.',
            'contrasena_ciudadano.required' => 'Escribe tu contraseña.',
            'contrasena_ciudadano.max' => 'La contraseña no puede tener más de :max caracteres.',
        ];
    }
}
