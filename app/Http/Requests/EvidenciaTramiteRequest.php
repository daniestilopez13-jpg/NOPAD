<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Foto que la empresa (rol operativo) sube a un trámite: POST /operativo/tramites/{id}/evidencias
 *
 * Revisa solo el formato (una foto jpg o png, peso, descripción y fecha, que es
 * obligatoria y no puede ser futura). Que quien sube sea un operativo activo,
 * que el trámite siga vigente y que la fecha no sea anterior a la creación del
 * trámite lo revisa EvidenciasTramiteService.
 */
class EvidenciaTramiteRequest extends FormRequest
{
    /**
     * La ruta ya exige auth:ciudadano y rol:operativo.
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
            'archivo' => [
                'required',
                'file',
                'mimes:jpg,jpeg,png',
                // La regla max de un archivo se mide en KB; config guarda bytes.
                'max:'.intdiv((int) config('nopad.evidencia_max_bytes'), 1024),
            ],
            'descripcion' => ['nullable', 'string', 'encoding:UTF-8', 'max:'.config('nopad.evidencia_descripcion_max')],
            'fecha_evidencia' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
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
            'archivo.required' => 'Elige una foto.',
            'archivo.file' => 'No se pudo subir el archivo.',
            'archivo.uploaded' => 'No se pudo subir el archivo. Inténtalo de nuevo.',
            'archivo.mimes' => 'La foto debe ser jpg o png.',
            'archivo.max' => 'La foto no puede pesar más de '
                .(config('nopad.evidencia_max_bytes') / 1024 / 1024).' MB.',
            'descripcion.string' => 'Escribe la descripción como texto.',
            'descripcion.encoding' => 'El texto tiene caracteres no válidos. Escríbelo de nuevo.',
            'descripcion.max' => 'La descripción no puede superar '
                .config('nopad.evidencia_descripcion_max').' caracteres.',
            'fecha_evidencia.required' => 'Escribe la fecha de la foto.',
            'fecha_evidencia.date_format' => 'Escribe una fecha válida.',
            'fecha_evidencia.before_or_equal' => 'La fecha no puede ser futura.',
        ];
    }
}
