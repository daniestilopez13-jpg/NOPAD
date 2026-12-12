<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Filtros del reporte: GET /reportes/solicitudes?estado=...&desde=AAAA-MM-DD&hasta=AAAA-MM-DD
 *
 * Todos son opcionales. Si alguno no es válido vuelve al reporte sin filtros
 * con el error; así un enlace mal escrito no puede quedar redirigiéndose a sí
 * mismo. El orden de las fechas y el rango máximo los revisa ReporteService.
 */
class ReporteRequest extends FormRequest
{
    /**
     * Ruta a la que vuelve cuando un filtro no es válido.
     *
     * @var string
     */
    protected $redirectRoute = 'reportes.solicitudes.index';

    /**
     * La ruta ya exige auth:ciudadano y rol:gestor,administrador.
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
            'desde' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'hasta' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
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
            'desde.date_format' => 'La fecha inicial no es válida.',
            'desde.before_or_equal' => 'La fecha inicial no puede ser posterior a hoy.',
            'hasta.date_format' => 'La fecha final no es válida.',
            'hasta.before_or_equal' => 'La fecha final no puede ser posterior a hoy.',
        ];
    }
}
