<?php

namespace App\Repositories\Eloquent;

use App\Repositories\Contracts\BaseRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Implementación Eloquent del CRUD común.
 * Cada repositorio concreto recibe su modelo por el constructor
 * y declara su tipo con @extends BaseRepository<Modelo>.
 *
 * La explicación de cada método está en BaseRepositoryInterface; aquí
 * se anota la consulta SQL equivalente.
 *
 * @template TModel of Model
 *
 * @implements BaseRepositoryInterface<TModel>
 */
abstract class BaseRepository implements BaseRepositoryInterface
{
    /**
     * Recibe el modelo de la tabla que maneja el repositorio.
     *
     * @param  TModel  $model
     */
    public function __construct(protected Model $model) {}

    /**
     * Consulta nueva sobre la tabla del modelo; los repositorios hijos
     * parten de aquí para armar sus consultas.
     *
     * @return Builder<TModel>
     */
    protected function query(): Builder
    {
        return $this->model->newQuery();
    }

    /** SELECT * FROM tabla; */
    public function all(array $relations = []): Collection
    {
        return $this->query()->with($relations)->get();
    }

    /** SELECT * FROM tabla LIMIT ? OFFSET ?; (más un COUNT(*) para el total de páginas) */
    public function paginate(int $perPage = 15, array $relations = []): LengthAwarePaginator
    {
        return $this->query()->with($relations)->paginate($perPage);
    }

    /** SELECT * FROM tabla WHERE llave_primaria = ? LIMIT 1; */
    public function find(int $id, array $relations = []): ?Model
    {
        return $this->query()->with($relations)->find($id);
    }

    /** Igual que find(), pero lanza ModelNotFoundException (404) si no existe. */
    public function findOrFail(int $id, array $relations = []): Model
    {
        return $this->query()->with($relations)->findOrFail($id);
    }

    /** INSERT INTO tabla (...) VALUES (...); */
    public function create(array $data): Model
    {
        return $this->query()->create($data);
    }

    /**
     * UPDATE tabla SET ... WHERE llave_primaria = ?;
     *
     * Primero lo busca (404 si no existe) para devolver el registro actualizado.
     */
    public function update(int $id, array $data): Model
    {
        $registro = $this->findOrFail($id);
        $registro->update($data);

        return $registro;
    }

    /** DELETE FROM tabla WHERE llave_primaria = ?; (404 si no existe) */
    public function delete(int $id): bool
    {
        return (bool) $this->findOrFail($id)->delete();
    }
}
