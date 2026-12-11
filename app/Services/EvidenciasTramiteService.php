<?php

namespace App\Services;

use App\Models\EvidenciasTramite;
use App\Models\Tramite;
use App\Repositories\Contracts\CiudadanoRepositoryInterface;
use App\Repositories\Contracts\EvidenciasTramiteRepositoryInterface;
use App\Repositories\Contracts\TramiteRepositoryInterface;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Reglas de negocio de las evidencias (fotos) que sube la empresa en un trámite.
 *
 *   - Solo las sube el rol operativo.
 *   - Solo mientras el trámite está vigente (asignado o en ejecución).
 *   - Debe ser una foto (jpg, jpeg o png) de máximo 20 MB (config/nopad.php).
 *   - Descripción máx. 250 caracteres.
 *   - La fecha de la evidencia no puede ser anterior a la fecha_creacion del trámite.
 *   - La ruta del archivo la genera este service al guardarlo.
 */
class EvidenciasTramiteService
{
    /** Recibe los repositorios de evidencias del trámite, de trámites y de ciudadanos (para revisar el rol). */
    public function __construct(
        private EvidenciasTramiteRepositoryInterface $evidencias,
        private TramiteRepositoryInterface $tramites,
        private CiudadanoRepositoryInterface $ciudadanos,
    ) {}

    /**
     * Evidencias de un trámite.
     *
     * @return Collection<int, EvidenciasTramite>
     */
    public function listarPorTramite(int $idTramite): Collection
    {
        return $this->evidencias->porTramite($idTramite);
    }

    /**
     * Guarda la foto y registra la evidencia del trámite.
     *
     * @param  string|null  $fecha  Fecha de la evidencia (Y-m-d); si no se envía, hoy.
     *
     * @throws AuthorizationException Si quien sube la foto no es un operativo activo.
     * @throws ModelNotFoundException Si el trámite no existe.
     * @throws ValidationException Trámite no vigente, archivo inválido, descripción larga o fecha anterior a la creación del trámite.
     */
    public function agregar(
        int $idTramite,
        int $idOperativo,
        UploadedFile $archivo,
        ?string $descripcion = null,
        ?string $fecha = null,
    ): EvidenciasTramite {
        $this->exigirRol($idOperativo, config('nopad.rol_operativo_id'));

        $tramite = $this->tramites->find($idTramite)
            ?? throw (new ModelNotFoundException)->setModel(Tramite::class, [$idTramite]);

        if (! in_array($tramite->estado_tramite, $this->estadosVigentes(), true)) {
            throw ValidationException::withMessages([
                'estado_tramite' => 'Solo se pueden subir fotos a un trámite asignado o en ejecución.',
            ]);
        }

        $descripcion = $descripcion !== null ? trim($descripcion) : null;
        $descripcion = $descripcion === '' ? null : $descripcion;

        $fecha = ($fecha !== null && trim($fecha) !== '')
            ? Carbon::parse($fecha)->startOfDay()
            : now()->startOfDay();

        $errores = $this->validarArchivo($archivo);

        if ($descripcion !== null && mb_strlen($descripcion) > config('nopad.evidencia_descripcion_max')) {
            $errores['descripcion'] = 'La descripción no puede superar '
                .config('nopad.evidencia_descripcion_max').' caracteres.';
        }

        if ($fecha->lt($tramite->fecha_creacion->copy()->startOfDay())) {
            $errores['fecha_evidencia'] = 'La fecha de la evidencia no puede ser anterior a la fecha de creación del trámite.';
        }

        if ($errores) {
            throw ValidationException::withMessages($errores);
        }

        $disco = config('nopad.evidencias_disco');
        $ruta = $archivo->store(config('nopad.evidencias_tramite_dir'), $disco);

        try {
            return $this->evidencias->create([
                'id_tramite' => $idTramite,
                'tipo_archivo' => config('nopad.evidencia_tipo'),
                'ruta_archivo' => $ruta,
                'fecha_evidencia' => $fecha->toDateString(),
                'descripcion' => $descripcion,
            ]);
        } catch (Throwable $e) {
            // Si no se pudo registrar, no deja el archivo huérfano.
            Storage::disk($disco)->delete($ruta);

            throw $e;
        }
    }

    /**
     * Estados en los que el trámite sigue vigente y admite fotos.
     *
     * @return array<int, string>
     */
    private function estadosVigentes(): array
    {
        return [
            config('nopad.estado_tramite.asignado'),
            config('nopad.estado_tramite.en_ejecucion'),
        ];
    }

    /**
     * Revisa que el archivo haya subido bien, que sea una foto jpg o png y que
     * no pase del peso máximo. Se detiene en el primer problema.
     *
     * @return array<string, string> Errores por campo (vacío si el archivo es válido).
     */
    private function validarArchivo(UploadedFile $archivo): array
    {
        if (! $archivo->isValid()) {
            return ['archivo' => 'No se pudo subir el archivo.'];
        }

        // guessExtension() mira el contenido, no el nombre: un .pdf renombrado a .jpg no pasa.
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

    /**
     * Quien actúa debe existir, estar activo y tener el rol requerido.
     *
     * @throws AuthorizationException
     */
    private function exigirRol(int $idActor, int $rolRequerido): void
    {
        $actor = $this->ciudadanos->find($idActor);

        if ($actor === null
            || (int) $actor->estado_ciudadano !== config('nopad.estado_activo')
            || (int) $actor->id_rol !== $rolRequerido) {
            throw new AuthorizationException('No tienes permiso para realizar esta acción.');
        }
    }
}
