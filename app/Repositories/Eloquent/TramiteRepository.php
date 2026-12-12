<?php

namespace App\Repositories\Eloquent;

use App\Models\Tramite;
use App\Repositories\Contracts\TramiteRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;

/**
 * Repositorio de la tabla `t_tramite`.
 *
 * Qué hace cada método está explicado en TramiteRepositoryInterface;
 * aquí se anota la consulta SQL equivalente.
 *
 * @extends BaseRepository<Tramite>
 */
class TramiteRepository extends BaseRepository implements TramiteRepositoryInterface
{
    /** Recibe el modelo Tramite (lo inyecta Laravel) y se lo pasa a BaseRepository. */
    public function __construct(Tramite $model)
    {
        parent::__construct($model);
    }

    /** SELECT * FROM t_tramite WHERE id_solicitud = ? ORDER BY fecha_creacion DESC; */
    public function porSolicitud(int $idSolicitud): Collection
    {
        return $this->query()
            ->with('empresa')
            ->where('id_solicitud', $idSolicitud)
            ->orderByDesc('fecha_creacion')
            ->get();
    }

    /** SELECT * FROM t_tramite WHERE id_solicitud = ? AND estado_tramite IN (...) ORDER BY fecha_creacion DESC LIMIT 1; */
    public function findPorSolicitudEnEstados(int $idSolicitud, array $estados): ?Tramite
    {
        return $this->query()
            ->with('empresa')
            ->where('id_solicitud', $idSolicitud)
            ->whereIn('estado_tramite', $estados)
            ->orderByDesc('fecha_creacion')
            ->first();
    }

    /** SELECT * FROM t_tramite WHERE id_empresas = ? ORDER BY fecha_creacion DESC; */
    public function porEmpresa(int $idEmpresa): Collection
    {
        return $this->query()
            ->with('solicitud')
            ->where('id_empresas', $idEmpresa)
            ->orderByDesc('fecha_creacion')
            ->get();
    }

    /**
     * SELECT t_tramite.* FROM t_tramite
     *   JOIN t_solicitud ON t_solicitud.id_solicitud = t_tramite.id_solicitud
     *  WHERE t_tramite.estado_tramite IN (...) AND t_solicitud.estado_solicitud = ?
     *  ORDER BY t_solicitud.fecha_reporte, t_solicitud.hora_reporte, t_tramite.id_tramite;
     * (más una consulta por relación: solicitud, residuo y empresa)
     */
    public function enCurso(array $estadosTramite, string $estadoSolicitud): Collection
    {
        return $this->query()
            ->select('t_tramite.*')
            ->join('t_solicitud', 't_solicitud.id_solicitud', '=', 't_tramite.id_solicitud')
            ->with(['solicitud.residuo', 'empresa'])
            ->whereIn('t_tramite.estado_tramite', $estadosTramite)
            ->where('t_solicitud.estado_solicitud', $estadoSolicitud)
            ->orderBy('t_solicitud.fecha_reporte')
            ->orderBy('t_solicitud.hora_reporte')
            ->orderBy('t_tramite.id_tramite')
            ->get();
    }

    /** UPDATE t_tramite SET estado_tramite = ? WHERE id_tramite = ?; */
    public function cambiarEstado(int $idTramite, string $estado): Tramite
    {
        return $this->update($idTramite, ['estado_tramite' => $estado]);
    }
}
