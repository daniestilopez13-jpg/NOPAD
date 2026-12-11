<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Formato del formulario para asignar una solicitud a una empresa
 * (POST /gestion/solicitudes/{id}/tramites).
 *
 * La empresa es opcional: si va vacía, TramiteService usa la empresa por
 * defecto del tipo de residuo. Que la solicitud siga pendiente, que la empresa
 * recolecte ese residuo y que el plazo no pase de 36 horas lo revisa el Service.
 */
class AsignarTramiteRequest extends FormRequest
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
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'id_empresas' => ['nullable', 'integer'],
            'observaciones' => ['nullable', 'string', 'max:500'],
            'fecha_limite' => ['nullable', 'date'],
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
            'id_empresas.integer' => 'Elige una empresa de la lista.',
            'observaciones.max' => 'Las observaciones no pueden tener más de :max caracteres.',
            'fecha_limite.date' => 'Escribe una fecha límite válida.',
        ];
    }
}
