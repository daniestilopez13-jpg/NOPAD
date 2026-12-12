<?php

namespace App\Services;

use App\Models\Solicitud;
use App\Models\Tramite;
use App\Repositories\Contracts\CiudadanoRepositoryInterface;
use App\Repositories\Contracts\EmpresaRecolectoraRepositoryInterface;
use App\Repositories\Contracts\SolicitudRepositoryInterface;
use App\Repositories\Contracts\TramiteRepositoryInterface;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Reglas de negocio de los trámites (asignación de una solicitud a una empresa).
 *
 *   - Asignar y reasignar: solo el gestor.
 *   - Cambiar el estado del trámite: solo el rol operativo (la empresa).
 *   - Solo se asigna una solicitud pendiente y la empresa debe recolectar
 *     ese tipo de residuo. Si no se elige empresa, se usa la de por defecto.
 *   - fecha_limite: máximo 36 horas desde fecha_creacion.
 *   - El estado del trámite mueve el de la solicitud:
 *       asignado     -> solicitud en_proceso
 *       finalizado   -> solicitud atendida
 *       cancelado    -> solicitud pendiente (para reasignar)
 */
class TramiteService
{
    /** Recibe los repositorios de trámites, solicitudes, empresas y ciudadanos (para revisar el rol). */
    public function __construct(
        private TramiteRepositoryInterface $tramites,
        private SolicitudRepositoryInterface $solicitudes,
        private EmpresaRecolectoraRepositoryInterface $empresas,
        private CiudadanoRepositoryInterface $ciudadanos,
    ) {}

    /**
     * Un trámite con su solicitud, empresa y evidencias.
     *
     * @throws ModelNotFoundException Si no existe (Laravel responde 404).
     */
    public function obtener(int $idTramite): Tramite
    {
        return $this->tramites->find($idTramite, ['solicitud', 'empresa', 'evidencias'])
            ?? throw (new ModelNotFoundException)->setModel(Tramite::class, [$idTramite]);
    }

    /**
     * Trámites de una solicitud (vigentes y anteriores), el más reciente primero.
     *
     * @return Collection<int, Tramite>
     */
    public function listarPorSolicitud(int $idSolicitud): Collection
    {
        return $this->tramites->porSolicitud($idSolicitud);
    }

    /**
     * Trámites en curso para la bandeja del operativo: asignados o en
     * ejecución, de solicitudes en proceso. La más antigua primero.
     *
     * @return Collection<int, Tramite>
     */
    public function listarVigentes(): Collection
    {
        return $this->tramites->enCurso(
            $this->estadosVigentes(),
            config('nopad.estado_solicitud.en_proceso'),
        );
    }

    /**
     * Trámites asignados a una empresa, el más reciente primero.
     *
     * @return Collection<int, Tramite>
     */
    public function listarPorEmpresa(int $idEmpresa): Collection
    {
        return $this->tramites->porEmpresa($idEmpresa);
    }

    /**
     * Empresas que pueden atender una solicitud (las de su tipo de residuo).
     *
     * @return Collection<int, \App\Models\EmpresaRecolectora>
     *
     * @throws ModelNotFoundException Si la solicitud no existe.
     */
    public function empresasDisponibles(int $idSolicitud): Collection
    {
        $solicitud = $this->solicitudes->find($idSolicitud)
            ?? throw (new ModelNotFoundException)->setModel(Solicitud::class, [$idSolicitud]);

        return $this->empresas->porTipoResiduo((int) $solicitud->id_residuo);
    }

    /**
     * Asigna una solicitud pendiente a una empresa.
     *
     * @param  array<string, mixed>  $datos  'observaciones' y, opcional, 'fecha_limite'.
     *
     * @throws AuthorizationException Si quien actúa no es un gestor activo.
     * @throws ModelNotFoundException Si la solicitud no existe.
     * @throws ValidationException Solicitud no pendiente, empresa inválida o plazo inválido.
     */
    public function asignar(int $idSolicitud, int $idGestor, ?int $idEmpresa = null, array $datos = []): Tramite
    {
        $this->exigirRol($idGestor, config('nopad.rol_gestor_id'));

        $solicitud = $this->solicitudes->findDetalle($idSolicitud)
            ?? throw (new ModelNotFoundException)->setModel(Solicitud::class, [$idSolicitud]);

        $datos = $this->normalizar($datos);
        $errores = [];

        if ($solicitud->estado_solicitud !== config('nopad.estado_solicitud.pendiente')) {
            $errores['id_solicitud'] = 'Solo se puede asignar una solicitud pendiente.';
        } elseif ($this->tramites->findPorSolicitudEnEstados($idSolicitud, $this->estadosVigentes()) !== null) {
            $errores['id_solicitud'] = 'La solicitud ya tiene un trámite vigente.';
        }

        $empresa = $idEmpresa !== null
            ? $this->empresas->find($idEmpresa)
            : $this->empresaPorDefecto($solicitud);

        if ($empresa === null) {
            $errores['id_empresas'] = 'No hay una empresa disponible para este tipo de residuo.';
        } elseif ((int) $empresa->id_tipo_residuo !== (int) $solicitud->id_residuo) {
            $errores['id_empresas'] = 'La empresa no recolecta este tipo de residuo.';
        }

        $creacion = now();
        $limite = $this->resolverLimite($creacion, $datos['fecha_limite'] ?? null, $errores);

        if ($errores) {
            throw ValidationException::withMessages($errores);
        }

        // El trámite nuevo y el paso de la solicitud a en_proceso se guardan juntos o ninguno.
        return DB::transaction(function () use ($solicitud, $empresa, $creacion, $limite, $datos) {
            $tramite = $this->tramites->create([
                'id_solicitud' => $solicitud->id_solicitud,
                'id_empresas' => $empresa->id_empresas,
                'observaciones' => $datos['observaciones'] ?? null,
                'fecha_creacion' => $creacion,
                'fecha_limite' => $limite,
                'estado_tramite' => config('nopad.estado_tramite.asignado'),
            ]);

            $this->solicitudes->cambiarEstado(
                $solicitud->id_solicitud,
                config('nopad.estado_solicitud.en_proceso'),
            );

            return $tramite;
        });
    }

    /**
     * Cambia el estado de un trámite. Solo el rol operativo.
     *
     * Pasos permitidos: asignado -> en_ejecucion | cancelado;
     * en_ejecucion -> finalizado | cancelado.
     *
     * @throws AuthorizationException Si quien actúa no es un operativo activo.
     * @throws ModelNotFoundException Si el trámite no existe.
     * @throws ValidationException Si el cambio de estado no está permitido.
     */
    public function cambiarEstado(int $idTramite, int $idOperativo, string $nuevoEstado): Tramite
    {
        $this->exigirRol($idOperativo, config('nopad.rol_operativo_id'));

        $tramite = $this->tramites->find($idTramite)
            ?? throw (new ModelNotFoundException)->setModel(Tramite::class, [$idTramite]);

        $permitidos = $this->transiciones()[$tramite->estado_tramite] ?? [];

        if (! in_array($nuevoEstado, $permitidos, true)) {
            throw ValidationException::withMessages([
                'estado_tramite' => 'No se puede pasar el trámite de "'.$this->nombreEstado($tramite->estado_tramite)
                    .'" a "'.$this->nombreEstado($nuevoEstado).'".',
            ]);
        }

        // El estado del trámite y el de su solicitud cambian juntos o ninguno.
        return DB::transaction(function () use ($idTramite, $nuevoEstado) {
            $actualizado = $this->tramites->cambiarEstado($idTramite, $nuevoEstado);

            $estadoSolicitud = match ($nuevoEstado) {
                config('nopad.estado_tramite.finalizado') => config('nopad.estado_solicitud.atendida'),
                config('nopad.estado_tramite.cancelado') => config('nopad.estado_solicitud.pendiente'),
                default => null,
            };

            if ($estadoSolicitud !== null) {
                $this->solicitudes->cambiarEstado($actualizado->id_solicitud, $estadoSolicitud);
            }

            return $actualizado;
        });
    }

    /**
     * Pasa un trámite vigente a otra empresa (corrige errores humanos).
     * El trámite vuelve a 'asignado' porque la empresa nueva aún no empieza.
     *
     * @throws AuthorizationException Si quien actúa no es un gestor activo.
     * @throws ModelNotFoundException Si el trámite no existe.
     * @throws ValidationException Trámite no vigente, misma empresa o empresa de otro tipo de residuo.
     */
    public function reasignar(int $idTramite, int $idGestor, int $idEmpresaNueva, ?string $observaciones = null): Tramite
    {
        $this->exigirRol($idGestor, config('nopad.rol_gestor_id'));

        $tramite = $this->tramites->find($idTramite)
            ?? throw (new ModelNotFoundException)->setModel(Tramite::class, [$idTramite]);

        $solicitud = $this->solicitudes->find((int) $tramite->id_solicitud)
            ?? throw (new ModelNotFoundException)->setModel(Solicitud::class, [$tramite->id_solicitud]);

        $empresa = $this->empresas->find($idEmpresaNueva);
        $errores = [];

        if (! in_array($tramite->estado_tramite, $this->estadosVigentes(), true)) {
            $errores['estado_tramite'] = 'Solo se puede reasignar un trámite asignado o en ejecución.';
        }

        if ($empresa === null) {
            $errores['id_empresas'] = 'La empresa seleccionada no existe.';
        } elseif ((int) $empresa->id_empresas === (int) $tramite->id_empresas) {
            $errores['id_empresas'] = 'La empresa nueva debe ser distinta de la actual.';
        } elseif ((int) $empresa->id_tipo_residuo !== (int) $solicitud->id_residuo) {
            $errores['id_empresas'] = 'La empresa no recolecta este tipo de residuo.';
        }

        if ($errores) {
            throw ValidationException::withMessages($errores);
        }

        $cambios = [
            'id_empresas' => $idEmpresaNueva,
            'estado_tramite' => config('nopad.estado_tramite.asignado'),
        ];

        $observaciones = $observaciones !== null ? trim($observaciones) : null;

        if ($observaciones !== null && $observaciones !== '') {
            $cambios['observaciones'] = $observaciones;
        }

        return $this->tramites->update($idTramite, $cambios);
    }

    /**
     * Estados en los que el trámite sigue vigente.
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
     * Nombre de un estado del trámite para los mensajes ("en ejecución" en
     * vez de "en_ejecucion"). Un estado desconocido se muestra tal cual.
     */
    private function nombreEstado(string $estado): string
    {
        return $estado === config('nopad.estado_tramite.en_ejecucion')
            ? 'en ejecución'
            : $estado;
    }

    /**
     * Cambios de estado permitidos: estado actual => estados a los que puede pasar.
     *
     * @return array<string, array<int, string>>
     */
    private function transiciones(): array
    {
        $t = config('nopad.estado_tramite');

        return [
            $t['asignado'] => [$t['en_ejecucion'], $t['cancelado']],
            $t['en_ejecucion'] => [$t['finalizado'], $t['cancelado']],
        ];
    }

    /**
     * Empresa que atiende por defecto según el tipo de residuo
     * (ordinarios: PromoAmbiental, especiales: AguasdeBogota).
     */
    private function empresaPorDefecto(Solicitud $solicitud): ?\App\Models\EmpresaRecolectora
    {
        $nombre = match ($solicitud->residuo?->nombre_tipo_residuo) {
            config('nopad.residuo.ordinarios') => config('nopad.empresa_defecto.ordinarios'),
            config('nopad.residuo.especiales') => config('nopad.empresa_defecto.especiales'),
            default => null,
        };

        return $nombre !== null ? $this->empresas->findByNombre($nombre) : null;
    }

    /**
     * Fecha límite del trámite: si no se envía, creación + 36 horas; si se
     * envía, no puede ser anterior a la creación ni pasar de 36 horas.
     *
     * @param  array<string, string>  $errores  Se le agrega el error si la fecha no es válida.
     */
    private function resolverLimite(Carbon $creacion, mixed $limite, array &$errores): Carbon
    {
        $maximo = $creacion->copy()->addHours(config('nopad.tramite_plazo_horas'));

        if ($limite === null) {
            return $maximo;
        }

        $limite = Carbon::parse($limite);

        if ($limite->lt($creacion)) {
            $errores['fecha_limite'] = 'La fecha límite no puede ser anterior a la fecha de creación.';
        } elseif ($limite->gt($maximo)) {
            $errores['fecha_limite'] = 'La fecha límite no puede superar '
                .config('nopad.tramite_plazo_horas').' horas desde la creación.';
        }

        return $limite;
    }

    /**
     * Quita espacios y convierte '' en NULL en las observaciones y la fecha límite.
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

        foreach (['observaciones', 'fecha_limite'] as $campo) {
            if (array_key_exists($campo, $datos) && $datos[$campo] === '') {
                $datos[$campo] = null;
            }
        }

        return $datos;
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
