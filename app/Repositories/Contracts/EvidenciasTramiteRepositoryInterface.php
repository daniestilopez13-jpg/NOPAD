<?php

namespace App\Repositories\Contracts;

use App\Models\EvidenciasTramite;
use Illuminate\Database\Eloquent\Collection;

/**
 * Contrato del repositorio de la tabla `t_evidencias_tramite`.
 *
 * @extends BaseRepositoryInterface<EvidenciasTramite>
 */
interface EvidenciasTramiteRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * Evidencias de un trámite.
     *
     * @return Collection<int, EvidenciasTramite>
     */
    public function porTramite(int $idTramite): Collection;
}
