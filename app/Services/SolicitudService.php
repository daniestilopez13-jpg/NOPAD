<?php

namespace App\Services;

use App\Models\Solicitud;
use App\Repositories\Contracts\CiudadanoRepositoryInterface;
use App\Repositories\Contracts\ResiduoRepositoryInterface;
use App\Repositories\Contracts\SolicitudRepositoryInterface;
use App\Repositories\Contracts\TramiteRepositoryInterface;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

/**
 * Reglas de negocio de las solicitudes de recolección.
 *
 *   - Una solicitud nueva queda 'pendiente' y con prioridad 'media'.
 *   - Debe elegir uno de los dos tipos de residuo; descripción máx. 250.
 *   - La UPZ es obligatoria y debe ser una de las UPZ de Chapinero (config/nopad.php).
 *   - El ciudadano solo ve y edita sus propias solicitudes.
 *   - La prioridad se recalcula según las horas desde su creación.
 *   - Solo el gestor la cierra, y solo si el trámite está finalizado.
 *   - No se borra: se cancela (solo si sigue pendiente).
 *
 * Los cambios de estado por el trámite (en_proceso, atendida, pendiente)
 * los hace TramiteService.
 */
class SolicitudService
{
    /**
     * Columnas que pueden quedar vacías; '' se guarda como NULL.
     *
     * @var array<int, string>
     */
    private const OPCIONALES = ['descripcion'];

    /**
     * Únicas columnas que se pueden cambiar al actualizar.
     *
     * @var array<int, string>
     */
    private const EDITABLES = ['id_residuo', 'direccion', 'upz', 'descripcion'];

    /** Recibe los repositorios de solicitudes, ciudadanos, tipos de residuo y trámites. */
    public function __construct(
        private SolicitudRepositoryInterface $solicitudes,
        private CiudadanoRepositoryInterface $ciudadanos,
        private ResiduoRepositoryInterface $residuos,
        private TramiteRepositoryInterface $tramites,
    ) {}

    /**
     * Una solicitud con su ciudadano, residuo, trámites, evidencias y calificación.
     *
     * @throws ModelNotFoundException Si no existe (Laravel responde 404).
     */
    public function obtener(int $idSolicitud): Solicitud
    {
        return $this->solicitudes->findDetalle($idSolicitud)
            ?? throw (new ModelNotFoundException)->setModel(Solicitud::class, [$idSolicitud]);
    }

    /**
     * Una solicitud con su detalle, solo si pertenece al ciudadano indicado.
     *
     * @throws ModelNotFoundException Si no existe (404).
     * @throws AuthorizationException Si es de otro ciudadano (403).
     */
    public function obtenerDelCiudadano(int $idSolicitud, int $idCiudadano): Solicitud
    {
        $solicitud = $this->obtener($idSolicitud);

        $this->exigirDueno($solicitud, $idCiudadano, 'ver');

        return $solicitud;
    }

    /**
     * Actualiza una solicitud, solo si pertenece al ciudadano indicado.
     * Las demás reglas son las de actualizar() (solo pendiente, campos editables).
     *
     * @param  array<string, mixed>  $datos
     *
     * @throws ModelNotFoundException Si no existe (404).
     * @throws AuthorizationException Si es de otro ciudadano (403).
     * @throws ValidationException Si ya no está pendiente o los datos no son válidos.
     */
    public function actualizarDelCiudadano(int $idSolicitud, int $idCiudadano, array $datos): Solicitud
    {
        $solicitud = $this->solicitudes->find($idSolicitud)
            ?? throw (new ModelNotFoundException)->setModel(Solicitud::class, [$idSolicitud]);

        $this->exigirDueno($solicitud, $idCiudadano, 'modificar');

        return $this->actualizar($idSolicitud, $datos);
    }

    /**
     * Solicitudes de un ciudadano, las más recientes primero.
     *
     * @return Collection<int, Solicitud>
     */
    public function listarPorCiudadano(int $idCiudadano): Collection
    {
        return $this->solicitudes->porCiudadano($idCiudadano);
    }

    /**
     * Solicitudes en un estado, de la más antigua a la más reciente.
     *
     * @return Collection<int, Solicitud>
     */
    public function listarPorEstado(string $estado): Collection
    {
        return $this->solicitudes->porEstado($estado);
    }

    /**
     * Registra una solicitud nueva (queda pendiente).
     *
     * @param  array<string, mixed>  $datos
     *
     * @throws ValidationException Ciudadano inválido, residuo inválido, descripción larga o prioridad inválida.
     */
    public function registrar(array $datos): Solicitud
    {
        $datos = $this->normalizar($datos);

        $this->validarReglas($datos, esNueva: true);

        $datos['prioridad'] ??= config('nopad.prioridad_defecto');
        $datos['fecha_reporte'] ??= now()->toDateString();
        $datos['hora_reporte'] ??= now()->format('H:i:s');
        // El estado y la fecha de cierre no los decide quien registra: siempre nace pendiente y abierta.
        $datos['estado_solicitud'] = config('nopad.estado_solicitud.pendiente');
        unset($datos['fecha_cierre']);

        return $this->solicitudes->create($datos);
    }

    /**
     * Actualiza los datos de una solicitud, solo mientras esté pendiente.
     *
     * @param  array<string, mixed>  $datos
     *
     * @throws ModelNotFoundException Si la solicitud no existe.
     * @throws ValidationException Si ya no está pendiente o los datos no son válidos.
     */
    public function actualizar(int $idSolicitud, array $datos): Solicitud
    {
        $solicitud = $this->solicitudes->find($idSolicitud)
            ?? throw (new ModelNotFoundException)->setModel(Solicitud::class, [$idSolicitud]);

        $this->exigirPendiente($solicitud, 'modificar');

        $datos = $this->normalizar(Arr::only($datos, self::EDITABLES));

        $this->validarReglas($datos, esNueva: false);

        return $this->solicitudes->update($idSolicitud, $datos);
    }

    /**
     * Cancela una solicitud (borrado lógico). La puede cancelar quien la creó
     * o un gestor, y solo mientras esté pendiente.
     *
     * @throws ModelNotFoundException Si la solicitud no existe.
     * @throws AuthorizationException Si quien actúa no es el dueño ni un gestor.
     * @throws ValidationException Si ya no está pendiente.
     */
    public function cancelar(int $idSolicitud, int $idActor): Solicitud
    {
        $solicitud = $this->solicitudes->find($idSolicitud)
            ?? throw (new ModelNotFoundException)->setModel(Solicitud::class, [$idSolicitud]);

        $actor = $this->ciudadanos->find($idActor);

        $esDueno = $actor !== null && (int) $actor->id_ciudadano === (int) $solicitud->id_ciudadano;
        $esGestor = $actor !== null && (int) $actor->id_rol === config('nopad.rol_gestor_id');

        if (! $esDueno && ! $esGestor) {
            throw new AuthorizationException('No tienes permiso para cancelar esta solicitud.');
        }

        $this->exigirPendiente($solicitud, 'cancelar');

        return $this->solicitudes->cambiarEstado($idSolicitud, config('nopad.estado_solicitud.cancelada'));
    }

    /**
     * Cierra una solicitud. Solo el gestor, solo si está atendida y solo si
     * su trámite está finalizado.
     *
     * @throws AuthorizationException Si quien actúa no es un gestor activo.
     * @throws ModelNotFoundException Si la solicitud no existe.
     * @throws ValidationException Si no está atendida o el trámite no está finalizado.
     */
    public function cerrar(int $idSolicitud, int $idGestor): Solicitud
    {
        $this->exigirRol($idGestor, config('nopad.rol_gestor_id'));

        $solicitud = $this->solicitudes->find($idSolicitud)
            ?? throw (new ModelNotFoundException)->setModel(Solicitud::class, [$idSolicitud]);

        if ($solicitud->estado_solicitud !== config('nopad.estado_solicitud.atendida')) {
            throw ValidationException::withMessages([
                'estado_solicitud' => 'Solo se puede cerrar una solicitud atendida.',
            ]);
        }

        $finalizado = $this->tramites->findPorSolicitudEnEstados(
            $idSolicitud,
            [config('nopad.estado_tramite.finalizado')],
        );

        if ($finalizado === null) {
            throw ValidationException::withMessages([
                'estado_solicitud' => 'No se puede cerrar: el trámite aún no está finalizado.',
            ]);
        }

        return $this->solicitudes->update($idSolicitud, [
            'estado_solicitud' => config('nopad.estado_solicitud.cerrada'),
            'fecha_cierre' => now()->toDateString(),
        ]);
    }

    /**
     * Prioridad que le corresponde a una solicitud según las horas que lleva
     * creada: hasta 12 h baja, hasta 24 h media, más de 24 h alta.
     */
    public function prioridadSegunAntiguedad(Solicitud $solicitud): string
    {
        $inicio = Carbon::parse($solicitud->fecha_reporte->toDateString().' '.$solicitud->hora_reporte);
        $horas = $inicio->diffInHours(now());

        return match (true) {
            $horas <= config('nopad.prioridad_baja_horas') => config('nopad.prioridad.baja'),
            $horas <= config('nopad.prioridad_media_horas') => config('nopad.prioridad.media'),
            default => config('nopad.prioridad.alta'),
        };
    }

    /**
     * Recalcula la prioridad de todas las solicitudes pendientes.
     *
     * @return int Cuántas solicitudes cambiaron de prioridad.
     */
    public function recalcularPrioridades(): int
    {
        $cambiadas = 0;

        foreach ($this->solicitudes->porEstado(config('nopad.estado_solicitud.pendiente')) as $solicitud) {
            $nueva = $this->prioridadSegunAntiguedad($solicitud);

            if ($nueva !== $solicitud->prioridad) {
                $this->solicitudes->update($solicitud->id_solicitud, ['prioridad' => $nueva]);
                $cambiadas++;
            }
        }

        return $cambiadas;
    }

    /**
     * Quita espacios, convierte '' en NULL en los opcionales y deja la
     * prioridad en minúsculas.
     *
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    private function normalizar(array $datos): array
    {
        foreach ($datos as $campo => $valor) {
            if (is_string($valor)) {
                $datos[$campo] = trim($valor);
            }
        }

        if (isset($datos['prioridad'])) {
            $datos['prioridad'] = mb_strtolower($datos['prioridad']);
        }

        foreach (self::OPCIONALES as $campo) {
            if (array_key_exists($campo, $datos) && $datos[$campo] === '') {
                $datos[$campo] = null;
            }
        }

        return $datos;
    }

    /**
     * Reglas de los datos de la solicitud. Junta todos los errores en una
     * sola excepción.
     *
     * Al registrar ($esNueva) se exigen el ciudadano activo, el residuo y la
     * UPZ; al actualizar solo se revisan los campos que llegan.
     *
     * @param  array<string, mixed>  $datos
     *
     * @throws ValidationException
     */
    private function validarReglas(array $datos, bool $esNueva): void
    {
        $errores = [];

        if ($esNueva
            && (empty($datos['id_ciudadano']) || ! $this->esCiudadanoActivo((int) $datos['id_ciudadano']))) {
            $errores['id_ciudadano'] = 'El ciudadano no existe o está inactivo.';
        }

        if ($esNueva || array_key_exists('id_residuo', $datos)) {
            if (empty($datos['id_residuo'])) {
                $errores['id_residuo'] = 'Debes elegir un tipo de residuo.';
            } elseif (! $this->esResiduoValido((int) $datos['id_residuo'])) {
                $errores['id_residuo'] = 'El tipo de residuo seleccionado no es válido.';
            }
        }

        if ($esNueva || array_key_exists('upz', $datos)) {
            if (empty($datos['upz'])) {
                $errores['upz'] = 'Debes elegir una UPZ.';
            } elseif (! in_array($datos['upz'], config('nopad.upz_chapinero'), true)) {
                $errores['upz'] = 'La UPZ seleccionada no es una UPZ de Chapinero.';
            }
        }

        if (isset($datos['descripcion'])
            && mb_strlen($datos['descripcion']) > config('nopad.solicitud_descripcion_max')) {
            $errores['descripcion'] = 'La descripción no puede superar '
                .config('nopad.solicitud_descripcion_max').' caracteres.';
        }

        if (isset($datos['prioridad'])
            && ! in_array($datos['prioridad'], array_values(config('nopad.prioridad')), true)) {
            $errores['prioridad'] = 'La prioridad debe ser baja, media o alta.';
        }

        if ($errores) {
            throw ValidationException::withMessages($errores);
        }
    }

    /**
     * Solo una solicitud pendiente se puede modificar o cancelar: una vez
     * asignada, la atiende la empresa.
     *
     * @param  string  $accion  Verbo para el mensaje ("modificar", "cancelar").
     *
     * @throws ValidationException
     */
    private function exigirPendiente(Solicitud $solicitud, string $accion): void
    {
        if ($solicitud->estado_solicitud !== config('nopad.estado_solicitud.pendiente')) {
            throw ValidationException::withMessages([
                'estado_solicitud' => "Solo se puede {$accion} una solicitud pendiente.",
            ]);
        }
    }

    /**
     * El ciudadano solo puede ver o modificar sus propias solicitudes.
     *
     * @param  string  $accion  Verbo para el mensaje ("ver", "modificar").
     *
     * @throws AuthorizationException Si la solicitud es de otro ciudadano (403).
     */
    private function exigirDueno(Solicitud $solicitud, int $idCiudadano, string $accion): void
    {
        if ((int) $solicitud->id_ciudadano !== $idCiudadano) {
            throw new AuthorizationException("No tienes permiso para {$accion} esta solicitud.");
        }
    }

    /** El ciudadano que registra la solicitud debe existir y estar activo. */
    private function esCiudadanoActivo(int $idCiudadano): bool
    {
        $ciudadano = $this->ciudadanos->find($idCiudadano);

        return $ciudadano !== null
            && (int) $ciudadano->estado_ciudadano === config('nopad.estado_activo');
    }

    /** Debe existir y ser uno de los dos tipos permitidos. */
    private function esResiduoValido(int $idTipoResiduo): bool
    {
        $residuo = $this->residuos->find($idTipoResiduo);

        return $residuo !== null
            && in_array($residuo->nombre_tipo_residuo, [
                config('nopad.residuo.ordinarios'),
                config('nopad.residuo.especiales'),
            ], true);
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
