<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Formato de los campos de una solicitud (editar). Para crear se usa
 * CrearSolicitudRequest, que agrega las fotos.
 *
 * No incluye id_ciudadano, estado ni prioridad: el controller toma el ciudadano
 * de la sesión y SolicitudService decide el resto. Si el tipo de residuo y la
 * UPZ son válidos lo vuelve a revisar el Service (reglas de negocio).
 */
class SolicitudRequest extends FormRequest
{
    /**
     * La ruta ya exige auth:ciudadano y rol:ciudadano; el dueño lo revisa el Service.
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
            'id_residuo' => ['required', 'integer'],
            'direccion' => ['required', 'string', 'encoding:UTF-8', 'max:150'],
            'upz' => ['required', 'string', Rule::in(config('nopad.upz_chapinero'))],
            'descripcion' => ['nullable', 'string', 'encoding:UTF-8', 'max:'.config('nopad.solicitud_descripcion_max')],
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
            'id_residuo.required' => 'Elige el tipo de residuo.',
            'id_residuo.integer' => 'Elige un tipo de residuo de la lista.',
            'direccion.required' => 'Escribe la dirección.',
            'direccion.encoding' => 'El texto tiene caracteres no válidos. Escríbelo de nuevo.',
            'direccion.max' => 'La dirección no puede tener más de :max caracteres.',
            'upz.required' => 'Elige la UPZ.',
            'upz.in' => 'Elige una UPZ de la lista.',
            'descripcion.encoding' => 'El texto tiene caracteres no válidos. Escríbelo de nuevo.',
            'descripcion.max' => 'La descripción no puede tener más de :max caracteres.',
        ];
    }
}
