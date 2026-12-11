<?php

namespace App\Services;

use App\Models\Residuo;
use App\Repositories\Contracts\ResiduoRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Consulta de los tipos de residuo. Solo existen dos (Ordinarios y
 * Especiales), por eso este service no crea ni modifica.
 */
class ResiduoService
{
    /** Recibe el repositorio de tipos de residuo. */
    public function __construct(
        private ResiduoRepositoryInterface $residuos,
    ) {}

    /**
     * Los tipos de residuo disponibles.
     *
     * @return Collection<int, Residuo>
     */
    public function listar(): Collection
    {
        return $this->residuos->all();
    }

    /**
     * Un tipo de residuo por su id.
     *
     * @throws ModelNotFoundException Si no existe (Laravel responde 404).
     */
    public function obtener(int $idTipoResiduo): Residuo
    {
        return $this->residuos->find($idTipoResiduo)
            ?? throw (new ModelNotFoundException)->setModel(Residuo::class, [$idTipoResiduo]);
    }

    /**
     * Un tipo de residuo por su nombre exacto ("Ordinarios" o "Especiales").
     *
     * @throws ModelNotFoundException Si no existe.
     */
    public function obtenerPorNombre(string $nombre): Residuo
    {
        return $this->residuos->findByNombre($nombre)
            ?? throw (new ModelNotFoundException)->setModel(Residuo::class, [$nombre]);
    }
}
