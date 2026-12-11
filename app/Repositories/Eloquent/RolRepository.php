<?php

namespace App\Repositories\Eloquent;

use App\Models\Rol;
use App\Repositories\Contracts\RolRepositoryInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Repositorio de la tabla `t_rol`.
 *
 * Qué hace cada método está explicado en RolRepositoryInterface;
 * aquí se anota la consulta SQL equivalente.
 *
 * @extends BaseRepository<Rol>
 */
class RolRepository extends BaseRepository implements RolRepositoryInterface
{
    /** Recibe el modelo Rol (lo inyecta Laravel) y se lo pasa a BaseRepository. */
    public function __construct(Rol $model)
    {
        parent::__construct($model);
    }

    /** SELECT EXISTS(SELECT 1 FROM t_rol WHERE nombre_rol = ? [AND id_rol <> ?]); */
    public function existeNombre(string $nombre, ?int $exceptoId = null): bool
    {
        return $this->query()
            ->where('nombre_rol', trim($nombre))
            ->when($exceptoId, fn (Builder $q) => $q->where('id_rol', '<>', $exceptoId))
            ->exists();
    }

    /** SELECT * FROM t_rol WHERE estado_rol = ? ORDER BY nombre_rol; */
    public function porEstado(int $estado): Collection
    {
        return $this->query()
            ->where('estado_rol', $estado)
            ->orderBy('nombre_rol')
            ->get();
    }
}
