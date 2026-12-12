<?php

namespace App\Repositories\Eloquent;

use App\Models\Ciudadano;
use App\Repositories\Contracts\CiudadanoRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Hash;

/**
 * Repositorio de la tabla `t_ciudadano`.
 *
 * Qué hace cada método está explicado en CiudadanoRepositoryInterface;
 * aquí se anota la consulta SQL equivalente.
 *
 * @extends BaseRepository<Ciudadano>
 */
class CiudadanoRepository extends BaseRepository implements CiudadanoRepositoryInterface
{
    /** @var array<int, string> */
    private const RELACIONES_BASICAS = ['rol'];

    /** Recibe el modelo Ciudadano (lo inyecta Laravel) y se lo pasa a BaseRepository. */
    public function __construct(Ciudadano $model)
    {
        parent::__construct($model);
    }

    /** SELECT * FROM t_ciudadano WHERE email_ciudadano = ? LIMIT 1; */
    public function findByEmail(string $email): ?Ciudadano
    {
        return $this->query()
            ->with(self::RELACIONES_BASICAS)
            ->where('email_ciudadano', mb_strtolower(trim($email)))
            ->first();
    }

    /**
     * La contraseña NO se busca con WHERE: está cifrada (hash). Se busca por
     * email y luego Hash::check() compara la clave escrita con el hash guardado.
     */
    public function findByCredenciales(string $email, string $contrasena): ?Ciudadano
    {
        $ciudadano = $this->findByEmail($email);

        if (! $ciudadano || ! $ciudadano->contrasena_ciudadano) {
            return null;
        }

        return Hash::check($contrasena, $ciudadano->contrasena_ciudadano) ? $ciudadano : null;
    }

    /** SELECT EXISTS(SELECT 1 FROM t_ciudadano WHERE email_ciudadano = ? [AND id_ciudadano <> ?]); */
    public function existeEmail(string $email, ?int $exceptoId = null): bool
    {
        return $this->query()
            ->where('email_ciudadano', mb_strtolower(trim($email)))
            ->when($exceptoId, fn (Builder $q) => $q->where('id_ciudadano', '<>', $exceptoId))
            ->exists();
    }

    /** SELECT * FROM t_ciudadano WHERE estado_ciudadano = ? ORDER BY apellido_ciudadano, nombre_ciudadano; */
    public function porEstado(int $estado): Collection
    {
        return $this->query()
            ->with(self::RELACIONES_BASICAS)
            ->where('estado_ciudadano', $estado)
            ->orderBy('apellido_ciudadano')
            ->orderBy('nombre_ciudadano')
            ->get();
    }

    /**
     * Filtro opcional por estado: con $estado solo trae las cuentas activas o
     * las inactivas; con null trae todas.
     *
     * SELECT * FROM t_ciudadano
     *  [WHERE (nombre_ciudadano LIKE ? OR apellido_ciudadano LIKE ? OR email_ciudadano LIKE ? OR telefono_ciudadano LIKE ?)]
     *  [AND estado_ciudadano = ?]
     *  ORDER BY apellido_ciudadano, nombre_ciudadano LIMIT ? OFFSET ?;
     */
    public function buscar(?string $termino, int $perPage = 15, ?int $estado = null): LengthAwarePaginator
    {
        $termino = trim((string) $termino);

        return $this->query()
            ->with(self::RELACIONES_BASICAS)
            ->when($termino !== '', function (Builder $q) use ($termino) {
                // Escapa % y _ para que se busquen como texto literal.
                $like = '%'.addcslashes($termino, '%_\\').'%';

                $q->where(function (Builder $sub) use ($like) {
                    $sub->where('nombre_ciudadano', 'like', $like)
                        ->orWhere('apellido_ciudadano', 'like', $like)
                        ->orWhere('email_ciudadano', 'like', $like)
                        ->orWhere('telefono_ciudadano', 'like', $like);
                });
            })
            ->when($estado !== null, fn (Builder $q) => $q->where('estado_ciudadano', $estado))
            ->orderBy('apellido_ciudadano')
            ->orderBy('nombre_ciudadano')
            ->paginate($perPage)
            ->withQueryString();
    }

    /** UPDATE t_ciudadano SET estado_ciudadano = ? WHERE id_ciudadano = ?; */
    public function cambiarEstado(int $idCiudadano, int $estado): Ciudadano
    {
        return $this->update($idCiudadano, ['estado_ciudadano' => $estado]);
    }
}
