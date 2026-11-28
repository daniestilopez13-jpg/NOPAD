<?php

namespace App\Services;

use App\Models\EvidenciasCiudadano;
use App\Models\Solicitud;
use App\Repositories\Contracts\EvidenciasCiudadanoRepositoryInterface;
use App\Repositories\Contracts\SolicitudRepositoryInterface;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Reglas de negocio de las evidencias (fotos) que adjunta el ciudadano.
 *
 *   - Solo el ciudadano dueño de la solicitud agrega evidencias.
 *   - Debe ser una foto (jpg, jpeg o png) de máximo 5 MB.
 *   - La fecha de la evidencia no puede ser anterior a la fecha del reporte.
 *   - La ruta del archivo la genera este service al guardarlo.
 */
class EvidenciasCiudadanoService
{
    public function __construct(
        private EvidenciasCiudadanoRepositoryInterface $evidencias,
        private SolicitudRepositoryInterface $solicitudes,
    ) {}

    /**
     * Evidencias de una solicitud.
     *
     * @return Collection<int, EvidenciasCiudadano>
     */
    public function listarPorSolicitud(int $idSolicitud): Collection
    {
        return $this->evidencias->porSolicitud($idSolicitud);
    }

    /**
     * Guarda la foto y registra la evidencia.
     *
     * @param  string|null  $fecha  Fecha de la evidencia (Y-m-d); si no se envía, hoy.
     *
     * @throws ModelNotFoundException Si la solicitud no existe.
     * @throws AuthorizationException Si quien sube la foto no es el dueño de la solicitud.
     * @throws ValidationException    Archivo inválido o fecha anterior al reporte.
     */
    public function agregar(int $idSolicitud, int $idCiudadano, UploadedFile $archivo, ?string $fecha = null): EvidenciasCiudadano
    {
        $solicitud = $this->solicitudes->find($idSolicitud)
            ?? throw (new ModelNotFoundException)->setModel(Solicitud::class, [$idSolicitud]);

        if ((int) $solicitud->id_ciudadano !== $idCiudadano) {
            throw new AuthorizationException('Solo quien creó la solicitud puede adjuntar evidencias.');
        }

        $fecha = ($fecha !== null && trim($fecha) !== '')
            ? Carbon::parse($fecha)->startOfDay()
            : now()->startOfDay();

        $errores = $this->validarArchivo($archivo);

        if ($fecha->lt($solicitud->fecha_reporte->copy()->startOfDay())) {
            $errores['fecha_evidencia'] = 'La fecha de la evidencia no puede ser anterior a la fecha del reporte.';
        }

        if ($errores) {
            throw ValidationException::withMessages($errores);
        }

        $disco = config('nopad.evidencias_disco');
        $ruta = $archivo->store(config('nopad.evidencias_ciudadano_dir'), $disco);

        try {
            return $this->evidencias->create([
                'id_solicitud' => $idSolicitud,
                'tipo_archivo' => config('nopad.evidencia_tipo'),
                'fecha_evidencia' => $fecha->toDateString(),
                'ruta_archivo' => $ruta,
            ]);
        } catch (Throwable $e) {
            // Si no se pudo registrar, no deja el archivo huérfano.
            Storage::disk($disco)->delete($ruta);

            throw $e;
        }
    }

    /**
     * @return array<string, string> Errores por campo (vacío si el archivo es válido).
     */
    private function validarArchivo(UploadedFile $archivo): array
    {
        if (! $archivo->isValid()) {
            return ['archivo' => 'No se pudo subir el archivo.'];
        }

        $extension = strtolower((string) $archivo->guessExtension());

        if (! in_array($extension, config('nopad.evidencia_extensiones'), true)) {
            return ['archivo' => 'El archivo debe ser una foto ('
                .implode(', ', config('nopad.evidencia_extensiones')).').'];
        }

        if ($archivo->getSize() > config('nopad.evidencia_max_bytes')) {
            return ['archivo' => 'La foto no puede pesar más de '
                .(config('nopad.evidencia_max_bytes') / 1024 / 1024).' MB.'];
        }

        return [];
    }
}
