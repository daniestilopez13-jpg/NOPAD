<?php

namespace App\Repositories\Contracts;

use App\Models\EmpresaRecolectora;
use Illuminate\Database\Eloquent\Collection;

/**
 * Contrato del repositorio de la tabla `t_empresas_recolectoras`.
 *
 * @extends BaseRepositoryInterface<EmpresaRecolectora>
 */
interface EmpresaRecolectoraRepositoryInterface extends BaseRepositoryInterface
{
    /** Busca una empresa por su nombre exacto, o null si no existe. */
    public function findByNombre(string $nombre): ?EmpresaRecolectora;

    /**
     * true si otra empresa ya usa ese NIT (UNIQUE uq_empresas_nit).
     *
     * @param  int|null  $exceptoId  Empresa que se edita (se excluye).
     */
    public function existeNit(string $nit, ?int $exceptoId = null): bool;

    /**
     * true si otra empresa ya usa ese nombre.
     *
     * @param  int|null  $exceptoId  Empresa que se edita (se excluye).
     */
    public function existeNombre(string $nombre, ?int $exceptoId = null): bool;

    /**
     * Empresas que recolectan un tipo de residuo (empresas disponibles).
     *
     * @return Collection<int, EmpresaRecolectora>
     */
    public function porTipoResiduo(int $idTipoResiduo): Collection;
}
