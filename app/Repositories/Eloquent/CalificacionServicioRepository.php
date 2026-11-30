<?php

namespace App\Repositories\Eloquent;

use App\Models\CalificacionServicio;
use App\Repositories\Contracts\CalificacionServicioRepositoryInterface;

/**
 * Repositorio de la tabla `t_calificacion_servicio`.
 *
 * @extends BaseRepository<CalificacionServicio>
 */
class CalificacionServicioRepository extends BaseRepository implements CalificacionServicioRepositoryInterface
{
    public function __construct(CalificacionServicio $model)
    {
        parent::__construct($model);
    }

    // SELECT * FROM t_calificacion_servicio WHERE id_solicitud = ? LIMIT 1;
    public function findBySolicitud(int $idSolicitud): ?CalificacionServicio
    {
        return $this->query()
            ->where('id_solicitud', $idSolicitud)
            ->first();
    }

    // SELECT EXISTS(SELECT 1 FROM t_calificacion_servicio WHERE id_solicitud = ?);
    public function existeParaSolicitud(int $idSolicitud): bool
    {
        return $this->query()
            ->where('id_solicitud', $idSolicitud)
            ->exists();
    }
}
