<?php

namespace App\Repositories\Eloquent;

use App\Models\EvidenciasCiudadano;
use App\Repositories\Contracts\EvidenciasCiudadanoRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;

/**
 * Repositorio de la tabla `t_evidencias_ciudadano`.
 *
 * Qué hace cada método está explicado en EvidenciasCiudadanoRepositoryInterface;
 * aquí se anota la consulta SQL equivalente.
 *
 * @extends BaseRepository<EvidenciasCiudadano>
 */
class EvidenciasCiudadanoRepository extends BaseRepository implements EvidenciasCiudadanoRepositoryInterface
{
    /** Recibe el modelo EvidenciasCiudadano (lo inyecta Laravel) y se lo pasa a BaseRepository. */
    public function __construct(EvidenciasCiudadano $model)
    {
        parent::__construct($model);
    }

    /** SELECT * FROM t_evidencias_ciudadano WHERE id_solicitud = ? ORDER BY fecha_evidencia; */
    public function porSolicitud(int $idSolicitud): Collection
    {
        return $this->query()
            ->where('id_solicitud', $idSolicitud)
            ->orderBy('fecha_evidencia')
            ->get();
    }
}
