<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Formato del formulario de crear solicitud: los campos de SolicitudRequest
 * más las fotos opcionales (máximo 3, jpg o png, 20 MB en total).
 */
class CrearSolicitudRequest extends SolicitudRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            ...EvidenciaCiudadanoRequest::reglasFotos(obligatorias: false),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            ...EvidenciaCiudadanoRequest::mensajesFotos(),
        ];
    }
}
