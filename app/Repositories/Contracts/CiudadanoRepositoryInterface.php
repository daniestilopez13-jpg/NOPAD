<?php

namespace App\Repositories\Contracts;

use App\Models\Ciudadano;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

/**
 * Contrato del repositorio de la tabla `t_ciudadano`.
 *
 * @extends BaseRepositoryInterface<Ciudadano>
 */
interface CiudadanoRepositoryInterface extends BaseRepositoryInterface
{
    /** Busca un ciudadano por su email, o null si no existe. */
    public function findByEmail(string $email): ?Ciudadano;

    /**
     * Busca por email y compara la contraseña con Hash::check().
     * Devuelve el ciudadano si las credenciales son correctas; si no, null.
     */
    public function findByCredenciales(string $email, string $contrasena): ?Ciudadano;

    /**
     * true si otro ciudadano ya usa ese email (UNIQUE uq_ciudadano_email).
     *
     * @param  int|null  $exceptoId  Ciudadano que se edita (se excluye).
     */
    public function existeEmail(string $email, ?int $exceptoId = null): bool;

    /**
     * Ciudadanos de un estado (1 activos, 0 inactivos).
     *
     * @return Collection<int, Ciudadano>
     */
    public function porEstado(int $estado): Collection;

    /**
     * Búsqueda paginada por nombre, apellido, email o teléfono, con filtro
     * opcional por estado.
     *
     * @param  int|null  $estado  1 activos, 0 inactivos, null todos.
     * @return LengthAwarePaginator<int, Ciudadano>
     */
    public function buscar(?string $termino, int $perPage = 15, ?int $estado = null): LengthAwarePaginator;

    /** Borrado lógico: cambia `estado_ciudadano` (1 activo, 0 inactivo). */
    public function cambiarEstado(int $idCiudadano, int $estado): Ciudadano;
}
