<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Filtro de la bandeja del gestor: GET /gestion/solicitudes?estado=...
 *
 * Si el estado no es válido vuelve a la bandeja sin filtro (pendientes) con el
 * error; así un enlace mal escrito no puede quedar redirigiéndose a sí mismo.
 */
class FiltroSolicitudesRequest extends FormRequest
{
    /**
     * Ruta a la que vuelve cuando el filtro no es válido.
     *
     * @var string
     */
    protected $redirectRoute = 'gestion.solicitudes.index';

    /**
     * La ruta ya exige auth:ciudadano y rol:gestor.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Reglas de formato de cada campo. Si alguna falla, vuelve a $redirectRoute con
     * los errores y el controller no llega a ejecutarse.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'estado' => ['nullable', 'string', Rule::in(array_values(config('nopad.estado_solicitud')))],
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
            'estado.in' => 'Elige un estado de la lista.',
        ];
    }

    /**
     * Estado elegido, o 'pendiente' si no se envió.
     */
    public function estado(): string
    {
        return $this->validated('estado') ?? config('nopad.estado_solicitud.pendiente');
    }
}
