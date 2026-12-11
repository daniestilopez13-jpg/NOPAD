<?php

namespace App\Repositories\Eloquent;

use App\Models\EvidenciasTramite;
use App\Repositories\Contracts\EvidenciasTramiteRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;

/**
 * Repositorio de la tabla `t_evidencias_tramite`.
 *
 * Qué hace cada método está explicado en EvidenciasTramiteRepositoryInterface;
 * aquí se anota la consulta SQL equivalente.
 *
 * @extends BaseRepository<EvidenciasTramite>
 */
class EvidenciasTramiteRepository extends BaseRepository implements EvidenciasTramiteRepositoryInterface
{
    /** Recibe el modelo EvidenciasTramite (lo inyecta Laravel) y se lo pasa a BaseRepository. */
    public function __construct(EvidenciasTramite $model)
    {
        parent::__construct($model);
    }

    /** SELECT * FROM t_evidencias_tramite WHERE id_tramite = ? ORDER BY fecha_evidencia; */
    public function porTramite(int $idTramite): Collection
    {
        return $this->query()
            ->where('id_tramite', $idTramite)
            ->orderBy('fecha_evidencia')
            ->get();
    }
}
