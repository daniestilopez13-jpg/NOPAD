<?php

namespace App\Services;

use App\Models\Rol;
use App\Repositories\Contracts\RolRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

/**
 * Reglas de negocio de los roles (ciudadano, gestor, administrador, operativo).
 *
 * Regla principal: el nombre del rol no puede repetirse.
 */
class RolService
{
    /** Recibe el repositorio de roles. */
    public function __construct(
        private RolRepositoryInterface $roles,
    ) {}

    /**
     * Listado paginado de roles.
     *
     * @return LengthAwarePaginator<int, Rol>
     */
    public function listar(int $perPage = 15): LengthAwarePaginator
    {
        return $this->roles->paginate($perPage);
    }

    /**
     * Un rol por su id.
     *
     * @throws ModelNotFoundException Si no existe (Laravel responde 404).
     */
    public function obtener(int $idRol): Rol
    {
        return $this->roles->find($idRol)
            ?? throw (new ModelNotFoundException)->setModel(Rol::class, [$idRol]);
    }

    /**
     * Registra un rol nuevo. Si no se envía estado, queda activo.
     *
     * @param  array<string, mixed>  $datos
     *
     * @throws ValidationException Nombre repetido.
     */
    public function registrar(array $datos): Rol
    {
        $datos = $this->normalizar($datos);

        $this->validarReglas($datos);

        $datos['estado_rol'] ??= config('nopad.estado_activo');

        return $this->roles->create($datos);
    }

    /**
     * Actualiza un rol.
     *
     * @param  array<string, mixed>  $datos
     *
     * @throws ModelNotFoundException Si el rol no existe.
     * @throws ValidationException Nombre repetido.
     */
    public function actualizar(int $idRol, array $datos): Rol
    {
        $datos = $this->normalizar($datos);

        $this->validarReglas($datos, $idRol);

        return $this->roles->update($idRol, $datos);
    }

    /**
     * Quita espacios y convierte la descripción vacía en NULL.
     *
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    private function normalizar(array $datos): array
    {
        foreach ($datos as $campo => $valor) {
            if (is_string($valor)) {
                $datos[$campo] = trim($valor);
            }
        }

        if (array_key_exists('descripcion_rol', $datos) && $datos['descripcion_rol'] === '') {
            $datos['descripcion_rol'] = null;
        }

        return $datos;
    }

    /**
     * Regla que depende de la base de datos: el nombre del rol no puede repetirse.
     *
     * @param  array<string, mixed>  $datos
     * @param  int|null  $exceptoId  Rol que se edita (se excluye de los repetidos).
     *
     * @throws ValidationException
     */
    private function validarReglas(array $datos, ?int $exceptoId = null): void
    {
        $errores = [];

        if (! empty($datos['nombre_rol'])
            && $this->roles->existeNombre($datos['nombre_rol'], $exceptoId)) {
            $errores['nombre_rol'] = 'Ya existe un rol con este nombre.';
        }

        if ($errores) {
            throw ValidationException::withMessages($errores);
        }
    }
}
