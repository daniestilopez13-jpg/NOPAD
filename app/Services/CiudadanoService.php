<?php

namespace App\Services;

use App\Models\Ciudadano;
use App\Repositories\Contracts\CiudadanoRepositoryInterface;
use App\Repositories\Contracts\RolRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

/**
 * Reglas de negocio de los ciudadanos.
 *
 *   - El email no puede repetirse y se guarda en minúsculas.
 *   - El rol debe existir y estar activo.
 *   - Un ciudadano nuevo queda activo y con rol ciudadano si no se indica otro.
 *   - No se borra: se inactiva (borrado lógico).
 */
class CiudadanoService
{
    /**
     * Columnas que pueden quedar vacías; '' se guarda como NULL.
     *
     * @var array<int, string>
     */
    private const OPCIONALES = ['telefono_ciudadano'];

    /** Recibe los repositorios de ciudadanos y de roles. */
    public function __construct(
        private CiudadanoRepositoryInterface $ciudadanos,
        private RolRepositoryInterface $roles,
    ) {}

    /**
     * Listado paginado con búsqueda por nombre, apellido, email o teléfono.
     *
     * @return LengthAwarePaginator<int, Ciudadano>
     */
    public function listar(?string $termino = null, int $perPage = 15): LengthAwarePaginator
    {
        return $this->ciudadanos->buscar($termino, $perPage);
    }

    /**
     * Un ciudadano con su rol.
     *
     * @throws ModelNotFoundException Si no existe (Laravel responde 404).
     */
    public function obtener(int $idCiudadano): Ciudadano
    {
        return $this->ciudadanos->find($idCiudadano, ['rol'])
            ?? throw (new ModelNotFoundException)->setModel(Ciudadano::class, [$idCiudadano]);
    }

    /**
     * Registra un ciudadano. Si no se envía rol, queda como ciudadano;
     * si no se envía estado, queda activo.
     *
     * @param  array<string, mixed>  $datos
     *
     * @throws ValidationException Email repetido o rol inválido.
     */
    public function registrar(array $datos): Ciudadano
    {
        $datos = $this->normalizar($datos);

        $datos['id_rol'] ??= config('nopad.rol_ciudadano_id');

        $this->validarReglas($datos);

        $datos['estado_ciudadano'] ??= config('nopad.estado_activo');

        // El cast 'hashed' del modelo cifra la contraseña al guardar.
        return $this->ciudadanos->create($datos);
    }

    /**
     * Actualiza los datos de un ciudadano. Si la contraseña llega vacía
     * se conserva la actual.
     *
     * @param  array<string, mixed>  $datos
     *
     * @throws ModelNotFoundException Si el ciudadano no existe.
     * @throws ValidationException Email repetido o rol inválido.
     */
    public function actualizar(int $idCiudadano, array $datos): Ciudadano
    {
        $datos = $this->normalizar($datos);

        $this->validarReglas($datos, $idCiudadano);

        return $this->ciudadanos->update($idCiudadano, $datos);
    }

    /**
     * Cambia la contraseña con la que el ciudadano inicia sesión.
     *
     * @throws ModelNotFoundException Si el ciudadano no existe.
     */
    public function cambiarContrasena(int $idCiudadano, string $nueva): Ciudadano
    {
        return $this->ciudadanos->update($idCiudadano, ['contrasena_ciudadano' => $nueva]);
    }

    /**
     * Borrado lógico: el ciudadano no puede iniciar sesión.
     *
     * @throws ModelNotFoundException Si el ciudadano no existe.
     */
    public function inactivar(int $idCiudadano): Ciudadano
    {
        return $this->ciudadanos->cambiarEstado($idCiudadano, config('nopad.estado_inactivo'));
    }

    /**
     * Vuelve a activar un ciudadano inactivo.
     *
     * @throws ModelNotFoundException Si el ciudadano no existe.
     */
    public function activar(int $idCiudadano): Ciudadano
    {
        return $this->ciudadanos->cambiarEstado($idCiudadano, config('nopad.estado_activo'));
    }

    /**
     * Limpia los datos antes de guardar:
     *   - quita espacios (la contraseña NO se recorta),
     *   - pasa el email a minúsculas (el login lo busca así),
     *   - convierte '' en NULL en los campos opcionales,
     *   - descarta la contraseña si viene vacía (conserva la actual).
     *
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    private function normalizar(array $datos): array
    {
        foreach ($datos as $campo => $valor) {
            if (is_string($valor) && $campo !== 'contrasena_ciudadano') {
                $datos[$campo] = trim($valor);
            }
        }

        if (isset($datos['email_ciudadano'])) {
            $datos['email_ciudadano'] = mb_strtolower($datos['email_ciudadano']);
        }

        foreach (self::OPCIONALES as $campo) {
            if (array_key_exists($campo, $datos) && $datos[$campo] === '') {
                $datos[$campo] = null;
            }
        }

        if (array_key_exists('contrasena_ciudadano', $datos) && blank($datos['contrasena_ciudadano'])) {
            unset($datos['contrasena_ciudadano']);
        }

        return $datos;
    }

    /**
     * Reglas que dependen de la base de datos. Junta todos los errores.
     *
     * @param  array<string, mixed>  $datos
     * @param  int|null  $exceptoId  Ciudadano que se edita (se excluye de los repetidos).
     *
     * @throws ValidationException
     */
    private function validarReglas(array $datos, ?int $exceptoId = null): void
    {
        $errores = [];

        if (! empty($datos['email_ciudadano'])
            && $this->ciudadanos->existeEmail($datos['email_ciudadano'], $exceptoId)) {
            $errores['email_ciudadano'] = 'Este email ya está registrado por otro ciudadano.';
        }

        if (isset($datos['id_rol']) && ! $this->esRolValido((int) $datos['id_rol'])) {
            $errores['id_rol'] = 'El rol seleccionado no es válido.';
        }

        if ($errores) {
            throw ValidationException::withMessages($errores);
        }
    }

    /**
     * La llave foránea solo exige que el rol exista; aquí se verifica
     * además que esté activo.
     */
    private function esRolValido(int $idRol): bool
    {
        $rol = $this->roles->find($idRol);

        return $rol !== null
            && (int) $rol->estado_rol === config('nopad.estado_activo');
    }
}
