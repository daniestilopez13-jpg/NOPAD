<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Formato del formulario para pasar un trámite vigente a otra empresa
 * (PUT /gestion/tramites/{id}).
 *
 * Que el trámite siga vigente y que la empresa nueva sea distinta y recolecte
 * ese tipo de residuo lo revisa TramiteService.
 */
class ReasignarTramiteRequest extends FormRequest
{
    /**
     * La ruta ya exige auth:ciudadano y rol:gestor.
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
            'id_empresas' => ['required', 'integer'],
            'observaciones' => ['nullable', 'string', 'encoding:UTF-8', 'max:500'],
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
            'id_empresas.required' => 'Elige la empresa nueva.',
            'id_empresas.integer' => 'Elige una empresa de la lista.',
            'observaciones.encoding' => 'El texto tiene caracteres no válidos. Escríbelo de nuevo.',
            'observaciones.max' => 'Las observaciones no pueden tener más de :max caracteres.',
        ];
    }
}
