<?php

namespace App\Repositories\Contracts;

use App\Models\Residuo;

/**
 * Contrato del repositorio de la tabla `t_residuo` (Ordinarios y Especiales).
 *
 * @extends BaseRepositoryInterface<Residuo>
 */
interface ResiduoRepositoryInterface extends BaseRepositoryInterface
{
    /** Busca un tipo de residuo por su nombre exacto, o null si no existe. */
    public function findByNombre(string $nombre): ?Residuo;
}
