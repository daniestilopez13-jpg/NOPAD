<?php

namespace App\Repositories\Contracts;

use App\Models\EvidenciasCiudadano;
use Illuminate\Database\Eloquent\Collection;

/**
 * Contrato del repositorio de la tabla `t_evidencias_ciudadano`.
 *
 * @extends BaseRepositoryInterface<EvidenciasCiudadano>
 */
interface EvidenciasCiudadanoRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * Evidencias de una solicitud.
     *
     * @return Collection<int, EvidenciasCiudadano>
     */
    public function porSolicitud(int $idSolicitud): Collection;
}
