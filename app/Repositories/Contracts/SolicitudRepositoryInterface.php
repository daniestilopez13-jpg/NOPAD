<?php

namespace App\Repositories\Contracts;

use App\Models\Solicitud;
use Illuminate\Database\Eloquent\Collection;

/**
 * Contrato del repositorio de la tabla `t_solicitud`.
 *
 * @extends BaseRepositoryInterface<Solicitud>
 */
interface SolicitudRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * Solicitudes de un ciudadano, las más recientes primero.
     *
     * @return Collection<int, Solicitud>
     */
    public function porCiudadano(int $idCiudadano): Collection;

    /**
     * Solicitudes en un estado, de la más antigua a la más reciente
     * (orden de creación).
     *
     * @return Collection<int, Solicitud>
     */
    public function porEstado(string $estado): Collection;

    /**
     * Una solicitud con su ciudadano, residuo, trámites (con empresa),
     * evidencias y calificación.
     */
    public function findDetalle(int $idSolicitud): ?Solicitud;

    /** Cambia solo `estado_solicitud`. */
    public function cambiarEstado(int $idSolicitud, string $estado): Solicitud;
}
