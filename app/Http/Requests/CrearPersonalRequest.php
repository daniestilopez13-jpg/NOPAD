<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Formato de los campos con los que el administrador crea una cuenta de
 * gestor u operativo: POST /admin/ciudadanos
 *
 * Aquí solo se revisa el formato. Que el rol sea gestor u operativo y que el
 * email no esté repetido lo revisa CiudadanoService::registrarPersonal()
 * (son reglas de negocio y de la base de datos). estado_ciudadano no está en
 * rules(), así que validated() no lo devuelve: la cuenta nace activa.
 */
class CrearPersonalRequest extends FormRequest
{
    /**
     * La ruta ya exige auth:ciudadano y rol:administrador.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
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
            'id_rol' => ['required', 'integer'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nombre_ciudadano.required' => 'Escribe el nombre.',
            'nombre_ciudadano.encoding' => 'El texto tiene caracteres no válidos. Escríbelo de nuevo.',
            'nombre_ciudadano.max' => 'El nombre no puede tener más de :max caracteres.',
            'apellido_ciudadano.required' => 'Escribe el apellido.',
            'apellido_ciudadano.encoding' => 'El texto tiene caracteres no válidos. Escríbelo de nuevo.',
            'apellido_ciudadano.max' => 'El apellido no puede tener más de :max caracteres.',
            'telefono_ciudadano.max' => 'El teléfono no puede tener más de :max caracteres.',
            'telefono_ciudadano.regex' => 'El teléfono solo puede tener números, espacios y un + al inicio.',
            'email_ciudadano.required' => 'Escribe el email.',
            'email_ciudadano.email' => 'Escribe un email válido.',
            'email_ciudadano.max' => 'El email no puede tener más de :max caracteres.',
            'contrasena_ciudadano.required' => 'Escribe una contraseña.',
            'contrasena_ciudadano.min' => 'La contraseña debe tener al menos :min caracteres.',
            'contrasena_ciudadano.max' => 'La contraseña no puede tener más de :max caracteres.',
            'contrasena_ciudadano.confirmed' => 'Las contraseñas no coinciden.',
            'id_rol.required' => 'Elige el rol de la cuenta.',
            'id_rol.integer' => 'Elige un rol de la lista.',
        ];
    }
}
