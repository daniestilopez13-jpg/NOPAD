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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Reglas de negocio de las evidencias (fotos) que adjunta el ciudadano.
 *
 *   - Solo el ciudadano dueño de la solicitud agrega evidencias.
 *   - Cada archivo debe ser una foto jpg o png (un .jpeg cuenta como jpg).
 *   - Por solicitud, contando las fotos ya guardadas más las nuevas:
 *     máximo 3 fotos y máximo 20 MB en total (config/nopad.php).
 *   - La fecha de la evidencia no puede ser anterior a la fecha del reporte.
 *   - La ruta del archivo la genera este service al guardarlo.
 *   - Se guardan todas las fotos o ninguna: si una falla, se borran las ya escritas.
 */
class EvidenciasCiudadanoService
{
    /** Recibe los repositorios de evidencias del ciudadano y de solicitudes. */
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
     * Peso en bytes de las fotos que la solicitud ya tiene guardadas
     * (la vista lo usa para avisar en el navegador antes de enviar).
     */
    public function bytesGuardados(int $idSolicitud): int
    {
        return $this->pesoDe($this->evidencias->porSolicitud($idSolicitud));
    }

    /**
     * Guarda una foto y registra la evidencia.
     *
     * @param  string|null  $fecha  Fecha de la evidencia (Y-m-d); si no se envía, hoy.
     *
     * @throws ModelNotFoundException Si la solicitud no existe.
     * @throws AuthorizationException Si quien sube la foto no es el dueño de la solicitud.
     * @throws ValidationException Archivo inválido, límite de fotos o de peso superado, o fecha anterior al reporte.
     */
    public function agregar(int $idSolicitud, int $idCiudadano, UploadedFile $archivo, ?string $fecha = null): EvidenciasCiudadano
    {
        return $this->agregarVarias($idSolicitud, $idCiudadano, [$archivo], $fecha)->first();
    }

    /**
     * Guarda varias fotos de una vez y registra una evidencia por cada una.
     * Primero valida todo; solo si todo es válido escribe los archivos.
     *
     * @param  array<int, UploadedFile>  $archivos
     * @param  string|null  $fecha  Fecha de las evidencias (Y-m-d); si no se envía, hoy.
     * @return Collection<int, EvidenciasCiudadano>
     *
     * @throws ModelNotFoundException Si la solicitud no existe.
     * @throws AuthorizationException Si quien sube las fotos no es el dueño de la solicitud.
     * @throws ValidationException Archivo inválido, límite de fotos o de peso superado, o fecha anterior al reporte.
     */
    public function agregarVarias(int $idSolicitud, int $idCiudadano, array $archivos, ?string $fecha = null): Collection
    {
        $solicitud = $this->solicitudes->find($idSolicitud)
            ?? throw (new ModelNotFoundException)->setModel(Solicitud::class, [$idSolicitud]);

        if ((int) $solicitud->id_ciudadano !== $idCiudadano) {
            throw new AuthorizationException('Solo quien creó la solicitud puede adjuntar evidencias.');
        }

        $fecha = ($fecha !== null && trim($fecha) !== '')
            ? Carbon::parse($fecha)->startOfDay()
            : now()->startOfDay();

        $errores = $this->validarArchivos($idSolicitud, $archivos);

        if ($fecha->lt($solicitud->fecha_reporte->copy()->startOfDay())) {
            $errores['fecha_evidencia'] = 'La fecha de la evidencia no puede ser anterior a la fecha del reporte.';
        }

        if ($errores) {
            throw ValidationException::withMessages($errores);
        }

        return $this->guardar($idSolicitud, $archivos, $fecha);
    }

    /**
     * Escribe los archivos y registra las evidencias dentro de una transacción.
     * Si algo falla, la transacción deshace las filas ya insertadas, se borran
     * los archivos que alcanzó a escribir en esta llamada y se relanza el error.
     *
     * @param  array<int, UploadedFile>  $archivos
     * @return Collection<int, EvidenciasCiudadano>
     */
    private function guardar(int $idSolicitud, array $archivos, Carbon $fecha): Collection
    {
        $disco = config('nopad.evidencias_disco');
        $rutas = [];

        try {
            return DB::transaction(function () use ($idSolicitud, $archivos, $fecha, $disco, &$rutas): Collection {
                $guardadas = new Collection;

                foreach ($archivos as $archivo) {
                    $ruta = $archivo->store(config('nopad.evidencias_ciudadano_dir'), $disco);
                    $rutas[] = $ruta;

                    $guardadas->push($this->evidencias->create([
                        'id_solicitud' => $idSolicitud,
                        'tipo_archivo' => config('nopad.evidencia_tipo'),
                        'fecha_evidencia' => $fecha->toDateString(),
                        'ruta_archivo' => $ruta,
                    ]));
                }

                return $guardadas;
            });
        } catch (Throwable $e) {
            // Ni filas (las deshizo la transacción) ni archivos huérfanos en el disco.
            Storage::disk($disco)->delete(array_filter($rutas));

            throw $e;
        }
    }

    /**
     * Revisa cada archivo y los límites acumulados de la solicitud.
     *
     * @param  array<int, UploadedFile>  $archivos
     * @return array<string, string> Errores por campo (vacío si todo es válido).
     */
    private function validarArchivos(int $idSolicitud, array $archivos): array
    {
        foreach ($archivos as $archivo) {
            if (! $archivo->isValid()) {
                return ['archivo' => 'No se pudo subir el archivo.'];
            }

            // guessExtension() mira el contenido, no el nombre: un .pdf renombrado a .jpg no pasa.
            $extension = strtolower((string) $archivo->guessExtension());

            if (! in_array($extension, config('nopad.evidencia_extensiones'), true)) {
                return ['archivo' => 'El archivo debe ser una foto ('
                    .implode(', ', config('nopad.evidencia_extensiones')).').'];
            }
        }

        $guardadas = $this->evidencias->porSolicitud($idSolicitud);
        $maxFotos = config('nopad.evidencias_ciudadano_max_fotos');

        if ($guardadas->count() + count($archivos) > $maxFotos) {
            return ['archivo' => "Una solicitud puede tener máximo {$maxFotos} fotos."
                .' Ya tiene '.$guardadas->count().'.'];
        }

        $maxBytes = config('nopad.evidencias_ciudadano_max_bytes_total');
        $bytesNuevos = array_sum(array_map(fn (UploadedFile $archivo) => $archivo->getSize(), $archivos));

        if ($this->pesoDe($guardadas) + $bytesNuevos > $maxBytes) {
            return ['archivo' => 'Las fotos de una solicitud no pueden pesar más de '
                .($maxBytes / 1024 / 1024).' MB en total.'];
        }

        return [];
    }

    /**
     * Peso en bytes de las fotos ya guardadas. La tabla no guarda el tamaño,
     * así que se lee del disco; si un archivo ya no existe, cuenta 0.
     *
     * @param  Collection<int, EvidenciasCiudadano>  $guardadas
     */
    private function pesoDe(Collection $guardadas): int
    {
        $disco = Storage::disk(config('nopad.evidencias_disco'));

        return $guardadas->sum(fn (EvidenciasCiudadano $evidencia) => $disco->exists($evidencia->ruta_archivo)
            ? $disco->size($evidencia->ruta_archivo)
            : 0);
    }
}
