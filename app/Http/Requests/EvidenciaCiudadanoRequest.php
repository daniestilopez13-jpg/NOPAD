<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/**
 * Formato de las fotos que el ciudadano sube desde el detalle de su solicitud.
 *
 * Revisa solo lo que llega en esta petición (máximo 3 fotos, jpg o png y
 * 20 MB en total). Las fotos que la solicitud ya tiene las cuenta
 * EvidenciasCiudadanoService, porque dependen de la base de datos.
 */
class EvidenciaCiudadanoRequest extends FormRequest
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
            ...self::reglasFotos(obligatorias: true),
            'fecha_evidencia' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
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
            ...self::mensajesFotos(),
            'fecha_evidencia.date_format' => 'Escribe una fecha válida.',
            'fecha_evidencia.before_or_equal' => 'La fecha no puede ser futura.',
        ];
    }

    /**
     * Reglas de las fotos, compartidas con CrearSolicitudRequest.
     *
     * @param  bool  $obligatorias  true en el detalle (subir fotos); false al crear la solicitud.
     * @return array<string, array<mixed>>
     */
    public static function reglasFotos(bool $obligatorias): array
    {
        $maxBytes = config('nopad.evidencias_ciudadano_max_bytes_total');

        return [
            'archivos' => [
                $obligatorias ? 'required' : 'nullable',
                'array',
                'max:'.config('nopad.evidencias_ciudadano_max_fotos'),
                // Peso total de las fotos de esta petición (la regla max de abajo mide cada foto por separado).
                function (string $attribute, mixed $value, Closure $fail) use ($maxBytes): void {
                    $total = collect(is_array($value) ? $value : [])
                        ->filter(fn (mixed $archivo) => $archivo instanceof UploadedFile)
                        ->sum(fn (UploadedFile $archivo) => $archivo->getSize());

                    if ($total > $maxBytes) {
                        $fail(self::mensajeDemasiadoPeso());
                    }
                },
            ],
            // La regla max de un archivo se mide en KB; config guarda bytes.
            'archivos.*' => ['file', 'mimes:jpg,jpeg,png', 'max:'.intdiv($maxBytes, 1024)],
        ];
    }

    /**
     * Mensajes de error de las fotos, compartidos con CrearSolicitudRequest.
     *
     * @return array<string, string>
     */
    public static function mensajesFotos(): array
    {
        return [
            'archivos.required' => 'Elige al menos una foto.',
            'archivos.array' => 'Elige las fotos desde el formulario.',
            'archivos.max' => self::mensajeDemasiadoPeso(),
            'archivos.*.file' => 'No se pudo subir una de las fotos.',
            'archivos.*.uploaded' => 'No se pudo subir una de las fotos. Inténtalo de nuevo.',
            'archivos.*.mimes' => 'Las fotos deben ser jpg o png.',
            'archivos.*.max' => self::mensajeDemasiadoPeso(),
        ];
    }

    /** "Las fotos pesan demasiado. Máximo 3 fotos y 20 MB en total." */
    public static function mensajeDemasiadoPeso(): string
    {
        return 'Las fotos pesan demasiado. Máximo '.config('nopad.evidencias_ciudadano_max_fotos')
            .' fotos y '.(config('nopad.evidencias_ciudadano_max_bytes_total') / 1024 / 1024).' MB en total.';
    }
}
