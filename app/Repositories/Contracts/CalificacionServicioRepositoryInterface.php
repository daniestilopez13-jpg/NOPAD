<?php

namespace App\Repositories\Contracts;

use App\Models\CalificacionServicio;

/**
 * Contrato del repositorio de la tabla `t_calificacion_servicio`.
 *
 * @extends BaseRepositoryInterface<CalificacionServicio>
 */
interface CalificacionServicioRepositoryInterface extends BaseRepositoryInterface
{
    /** La calificación de una solicitud, o null si aún no la tiene. */
    public function findBySolicitud(int $idSolicitud): ?CalificacionServicio;

    /** true si la solicitud ya fue calificada (UNIQUE uq_calificacion_solicitud). */
    public function existeParaSolicitud(int $idSolicitud): bool;
}
