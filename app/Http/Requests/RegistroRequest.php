<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Formato de los campos del registro público de ciudadanos.
 *
 * No incluye id_rol ni estado_ciudadano: validated() solo devuelve los campos
 * de rules(), así nadie puede darse otro rol desde el formulario.
 * El email repetido lo revisa CiudadanoService (depende de la base de datos).
 */
class RegistroRequest extends FormRequest
{
    /**
     * Cualquier visitante sin sesión puede registrarse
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
     * encoding:UTF-8 frena el texto mal codificado: MySQL no lo guarda y sin
     * esta regla terminaría en un error 500.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'nombre_ciudadano' => ['required', 'string', 'encoding:UTF-8', 'max:80'],
            'apellido_ciudadano' => ['required', 'string', 'encoding:UTF-8', 'max:80'],
            'telefono_ciudadano' => ['nullable', 'string', 'max:20', 'regex:/^\+?[0-9 ]{7,19}$/'],
            'email_ciudadano' => ['required', 'string', 'email', 'max:120'],
            // bcrypt solo usa los primeros 72 bytes de la contraseña.
            'contrasena_ciudadano' => ['required', 'string', 'min:8', 'max:72', 'confirmed'],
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
            'nombre_ciudadano.required' => 'Escribe tu nombre.',
            'nombre_ciudadano.encoding' => 'El texto tiene caracteres no válidos. Escríbelo de nuevo.',
            'nombre_ciudadano.max' => 'El nombre no puede tener más de :max caracteres.',
            'apellido_ciudadano.required' => 'Escribe tu apellido.',
            'apellido_ciudadano.encoding' => 'El texto tiene caracteres no válidos. Escríbelo de nuevo.',
            'apellido_ciudadano.max' => 'El apellido no puede tener más de :max caracteres.',
            'telefono_ciudadano.max' => 'El teléfono no puede tener más de :max caracteres.',
            'telefono_ciudadano.regex' => 'El teléfono solo puede tener números, espacios y un + al inicio.',
            'email_ciudadano.required' => 'Escribe tu email.',
            'email_ciudadano.email' => 'Escribe un email válido.',
            'email_ciudadano.max' => 'El email no puede tener más de :max caracteres.',
            'contrasena_ciudadano.required' => 'Escribe una contraseña.',
            'contrasena_ciudadano.min' => 'La contraseña debe tener al menos :min caracteres.',
            'contrasena_ciudadano.max' => 'La contraseña no puede tener más de :max caracteres.',
            'contrasena_ciudadano.confirmed' => 'Las contraseñas no coinciden.',
        ];
    }
}
