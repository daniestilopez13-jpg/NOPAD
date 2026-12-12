<?php

namespace App\Repositories\Eloquent;

use App\Models\Residuo;
use App\Repositories\Contracts\ResiduoRepositoryInterface;

/**
 * Repositorio de la tabla `t_residuo`.
 *
 * Qué hace cada método está explicado en ResiduoRepositoryInterface;
 * aquí se anota la consulta SQL equivalente.
 *
 * @extends BaseRepository<Residuo>
 */
class ResiduoRepository extends BaseRepository implements ResiduoRepositoryInterface
{
    /** Recibe el modelo Residuo (lo inyecta Laravel) y se lo pasa a BaseRepository. */
    public function __construct(Residuo $model)
    {
        parent::__construct($model);
    }

    /** SELECT * FROM t_residuo WHERE nombre_tipo_residuo = ? LIMIT 1; */
    public function findByNombre(string $nombre): ?Residuo
    {
        return $this->query()
            ->where('nombre_tipo_residuo', trim($nombre))
            ->first();
    }
}
