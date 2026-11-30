<?php

namespace App\Repositories\Eloquent;

use App\Models\Tramite;
use App\Repositories\Contracts\TramiteRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;

/**
 * Repositorio de la tabla `t_tramite`.
 *
 * @extends BaseRepository<Tramite>
 */
class TramiteRepository extends BaseRepository implements TramiteRepositoryInterface
{
    public function __construct(Tramite $model)
    {
        parent::__construct($model);
    }

    // SELECT * FROM t_tramite WHERE id_solicitud = ? ORDER BY fecha_creacion DESC;
    public function porSolicitud(int $idSolicitud): Collection
    {
        return $this->query()
            ->with('empresa')
            ->where('id_solicitud', $idSolicitud)
            ->orderByDesc('fecha_creacion')
            ->get();
    }

    // SELECT * FROM t_tramite WHERE id_solicitud = ? AND estado_tramite IN (...) ORDER BY fecha_creacion DESC LIMIT 1;
    public function findPorSolicitudEnEstados(int $idSolicitud, array $estados): ?Tramite
    {
        return $this->query()
            ->with('empresa')
            ->where('id_solicitud', $idSolicitud)
            ->whereIn('estado_tramite', $estados)
            ->orderByDesc('fecha_creacion')
            ->first();
    }

    // SELECT * FROM t_tramite WHERE id_empresas = ? ORDER BY fecha_creacion DESC;
    public function porEmpresa(int $idEmpresa): Collection
    {
        return $this->query()
            ->with('solicitud')
            ->where('id_empresas', $idEmpresa)
            ->orderByDesc('fecha_creacion')
            ->get();
    }

    // UPDATE t_tramite SET estado_tramite = ? WHERE id_tramite = ?;
    public function cambiarEstado(int $idTramite, string $estado): Tramite
    {
        return $this->update($idTramite, ['estado_tramite' => $estado]);
    }
}
