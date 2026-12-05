<?php

namespace App\Repositories\Contracts;

use App\Models\Tramite;
use Illuminate\Database\Eloquent\Collection;

/**
 * Contrato del repositorio de la tabla `t_tramite`.
 *
 * @extends BaseRepositoryInterface<Tramite>
 */
interface TramiteRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * Trámites de una solicitud, con su empresa, el más reciente primero.
     *
     * @return Collection<int, Tramite>
     */
    public function porSolicitud(int $idSolicitud): Collection;

    /**
     * El trámite más reciente de una solicitud cuyo estado esté en la lista,
     * p. ej. ['asignado', 'en_ejecucion'] para el trámite vigente.
     *
     * @param  array<int, string>  $estados
     */
    public function findPorSolicitudEnEstados(int $idSolicitud, array $estados): ?Tramite;

    /**
     * Trámites de una empresa.
     *
     * @return Collection<int, Tramite>
     */
    public function porEmpresa(int $idEmpresa): Collection;

    /**
     * Trámites en alguno de los estados dados cuya solicitud está en el estado
     * indicado, con la solicitud (y su residuo) y la empresa ya cargadas. La
     * solicitud reportada primero va primero.
     *
     * @param  array<int, string>  $estadosTramite
     * @return Collection<int, Tramite>
     */
    public function enCurso(array $estadosTramite, string $estadoSolicitud): Collection;

    /** Cambia solo `estado_tramite`. */
    public function cambiarEstado(int $idTramite, string $estado): Tramite;
}
