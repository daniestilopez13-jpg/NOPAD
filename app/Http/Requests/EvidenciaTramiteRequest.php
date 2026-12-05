<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Foto que la empresa (rol operativo) sube a un trámite: POST /operativo/tramites/{id}/evidencias
 *
 * Revisa solo el formato (una foto jpg o png, peso, descripción y fecha, que es
 * obligatoria y no puede ser futura). Que quien
 * sube sea un operativo activo y que la fecha no sea anterior a la creación del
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
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'archivo' => [
                'required',
                'file',
                'mimes:jpg,jpeg,png',
                'max:'.intdiv((int) config('nopad.evidencia_max_bytes'), 1024),
            ],
            'descripcion' => ['nullable', 'string', 'max:'.config('nopad.evidencia_descripcion_max')],
            'fecha_evidencia' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
        ];
    }

    /**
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
            'descripcion.max' => 'La descripción no puede superar '
                .config('nopad.evidencia_descripcion_max').' caracteres.',
            'fecha_evidencia.required' => 'Escribe la fecha de la foto.',
            'fecha_evidencia.date_format' => 'Escribe una fecha válida.',
            'fecha_evidencia.before_or_equal' => 'La fecha no puede ser futura.',
        ];
    }
}
