<?php

namespace App\Repositories\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Operaciones CRUD comunes a todos los repositorios.
 *
 * Un repositorio es la única capa que habla con la base de datos: los
 * Services le piden datos por estos métodos y nunca escriben consultas.
 * Así, las reglas de negocio no dependen de cómo se guardan los datos.
 *
 * Genérico en PHPDoc: TModel es el modelo que maneja cada repositorio
 * (p. ej. BaseRepositoryInterface<Cliente>). PHP lo ignora al ejecutar,
 * pero el IDE y PHPStan/Larastan lo usan para inferir los tipos.
 *
 * @template TModel of Model
 */
interface BaseRepositoryInterface
{
    /**
     * Todos los registros de la tabla.
     *
     * @param  array<int, string>  $relations  Relaciones que se cargan de una vez (evita una consulta por fila).
     * @return Collection<int, TModel>
     */
    public function all(array $relations = []): Collection;

    /**
     * Una página de registros.
     *
     * @param  int  $perPage  Registros por página.
     * @param  array<int, string>  $relations  Relaciones que se cargan de una vez.
     * @return LengthAwarePaginator<int, TModel>
     */
    public function paginate(int $perPage = 15, array $relations = []): LengthAwarePaginator;

    /**
     * Un registro por su llave primaria.
     *
     * @param  array<int, string>  $relations  Relaciones que se cargan de una vez.
     * @return TModel|null null si no existe.
     */
    public function find(int $id, array $relations = []): ?Model;

    /**
     * Un registro por su llave primaria; si no existe, lanza una excepción.
     *
     * @param  array<int, string>  $relations  Relaciones que se cargan de una vez.
     * @return TModel
     *
     * @throws ModelNotFoundException Si no existe (Laravel responde 404).
     */
    public function findOrFail(int $id, array $relations = []): Model;

    /**
     * Inserta un registro nuevo.
     *
     * @param  array<string, mixed>  $data  Columna => valor (solo las columnas $fillable del modelo).
     * @return TModel El registro creado, con su id.
     */
    public function create(array $data): Model;

    /**
     * Cambia las columnas indicadas de un registro.
     *
     * @param  array<string, mixed>  $data  Columna => valor nuevo.
     * @return TModel El registro ya actualizado.
     *
     * @throws ModelNotFoundException Si no existe.
     */
    public function update(int $id, array $data): Model;

    /**
     * Borra un registro de la tabla (borrado físico). Hoy ningún Service lo
     * usa: las reglas de NOPAD piden borrado lógico (inactivar o cancelar).
     *
     * @return bool true si se borró.
     *
     * @throws ModelNotFoundException Si no existe.
     */
    public function delete(int $id): bool;
}
