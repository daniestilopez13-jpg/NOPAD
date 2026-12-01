<?php

namespace App\Repositories\Eloquent;

use App\Models\EvidenciasTramite;
use App\Repositories\Contracts\EvidenciasTramiteRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;

/**
 * Repositorio de la tabla `t_evidencias_tramite`.
 *
 * @extends BaseRepository<EvidenciasTramite>
 */
class EvidenciasTramiteRepository extends BaseRepository implements EvidenciasTramiteRepositoryInterface
{
    public function __construct(EvidenciasTramite $model)
    {
        parent::__construct($model);
    }

    // SELECT * FROM t_evidencias_tramite WHERE id_tramite = ? ORDER BY fecha_evidencia;
    public function porTramite(int $idTramite): Collection
    {
        return $this->query()
            ->where('id_tramite', $idTramite)
            ->orderBy('fecha_evidencia')
            ->get();
    }
}
