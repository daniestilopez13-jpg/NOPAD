<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Formato de los campos de la calificación del servicio.
 *
 * No incluye id_solicitud ni la fecha: la solicitud viene en la URL y
 * CalificacionServicioService pone la fecha. Que la solicitud sea del
 * ciudadano, esté cerrada y no esté ya calificada lo revisa el Service.
 */
class CalificacionRequest extends FormRequest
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
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'puntuacion' => [
                'required',
                'integer',
                'between:'.config('nopad.calificacion_min').','.config('nopad.calificacion_max'),
            ],
            'comentario' => ['nullable', 'string', 'max:'.config('nopad.calificacion_comentario_max')],
        ];
    }

    /**
     * Mensajes de error en español que ve el usuario (campo.regla => texto).
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        $entre = 'La puntuación debe estar entre '.config('nopad.calificacion_min')
            .' y '.config('nopad.calificacion_max').'.';

        return [
            'puntuacion.required' => 'Elige una puntuación.',
            'puntuacion.integer' => $entre,
            'puntuacion.between' => $entre,
            'comentario.string' => 'Escribe el comentario como texto.',
            'comentario.max' => 'El comentario no puede tener más de :max caracteres.',
        ];
    }
}
