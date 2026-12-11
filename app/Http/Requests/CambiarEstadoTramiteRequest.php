<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Nuevo estado que el operativo le pone a un trámite: PATCH /operativo/tramites/{id}/estado
 *
 * Solo revisa que sea uno de los estados a los que se puede llegar. Si el paso
 * desde el estado actual está permitido (asignado -> en_ejecucion, etc.) lo
 * decide TramiteService.
 */
class CambiarEstadoTramiteRequest extends FormRequest
{
    /**
     * La ruta ya exige auth:ciudadano y rol:operativo; el rol activo lo revisa el Service.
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
        $estados = config('nopad.estado_tramite');

        return [
            'estado_tramite' => [
                'required',
                'string',
                Rule::in([$estados['en_ejecucion'], $estados['finalizado'], $estados['cancelado']]),
            ],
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
            'estado_tramite.required' => 'Elige el nuevo estado del trámite.',
            'estado_tramite.in' => 'Elige un estado válido.',
        ];
    }
}
