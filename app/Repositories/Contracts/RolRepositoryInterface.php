<?php

namespace App\Repositories\Contracts;

use App\Models\Rol;
use Illuminate\Database\Eloquent\Collection;

/**
 * Contrato del repositorio de la tabla `t_rol`.
 *
 * @extends BaseRepositoryInterface<Rol>
 */
interface RolRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * true si otro rol ya usa ese nombre (UNIQUE uq_rol_nombre).
     *
     * @param  int|null  $exceptoId  Rol que se edita (se excluye).
     */
    public function existeNombre(string $nombre, ?int $exceptoId = null): bool;

    /**
     * Roles de un estado (1 activos, 0 inactivos), ordenados por nombre.
     *
     * @return Collection<int, Rol>
     */
    public function porEstado(int $estado): Collection;
}
