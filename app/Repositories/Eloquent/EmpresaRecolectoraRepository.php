<?php

namespace App\Repositories\Eloquent;

use App\Models\EmpresaRecolectora;
use App\Repositories\Contracts\EmpresaRecolectoraRepositoryInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Repositorio de la tabla `t_empresas_recolectoras`.
 *
 * Qué hace cada método está explicado en EmpresaRecolectoraRepositoryInterface;
 * aquí se anota la consulta SQL equivalente.
 *
 * @extends BaseRepository<EmpresaRecolectora>
 */
class EmpresaRecolectoraRepository extends BaseRepository implements EmpresaRecolectoraRepositoryInterface
{
    /** Recibe el modelo EmpresaRecolectora (lo inyecta Laravel) y se lo pasa a BaseRepository. */
    public function __construct(EmpresaRecolectora $model)
    {
        parent::__construct($model);
    }

    /** SELECT * FROM t_empresas_recolectoras WHERE nombre = ? LIMIT 1; */
    public function findByNombre(string $nombre): ?EmpresaRecolectora
    {
        return $this->query()
            ->with('residuo')
            ->where('nombre', trim($nombre))
            ->first();
    }

    /** SELECT EXISTS(SELECT 1 FROM t_empresas_recolectoras WHERE nit = ? [AND id_empresas <> ?]); */
    public function existeNit(string $nit, ?int $exceptoId = null): bool
    {
        return $this->query()
            ->where('nit', trim($nit))
            ->when($exceptoId, fn (Builder $q) => $q->where('id_empresas', '<>', $exceptoId))
            ->exists();
    }

    /** SELECT EXISTS(SELECT 1 FROM t_empresas_recolectoras WHERE nombre = ? [AND id_empresas <> ?]); */
    public function existeNombre(string $nombre, ?int $exceptoId = null): bool
    {
        return $this->query()
            ->where('nombre', trim($nombre))
            ->when($exceptoId, fn (Builder $q) => $q->where('id_empresas', '<>', $exceptoId))
            ->exists();
    }

    /** SELECT * FROM t_empresas_recolectoras WHERE id_tipo_residuo = ? ORDER BY nombre; */
    public function porTipoResiduo(int $idTipoResiduo): Collection
    {
        return $this->query()
            ->with('residuo')
            ->where('id_tipo_residuo', $idTipoResiduo)
            ->orderBy('nombre')
            ->get();
    }
}
