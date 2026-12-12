<?php

namespace App\Repositories\Eloquent;

use App\Models\Solicitud;
use App\Repositories\Contracts\SolicitudRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\LazyCollection;
use InvalidArgumentException;

/**
 * Repositorio de la tabla `t_solicitud`.
 *
 * Qué hace cada método está explicado en SolicitudRepositoryInterface;
 * aquí se anota la consulta SQL equivalente.
 *
 * @extends BaseRepository<Solicitud>
 */
class SolicitudRepository extends BaseRepository implements SolicitudRepositoryInterface
{
    /** Columnas por las que se puede agrupar el reporte (contarPor). */
    private const COLUMNAS_CONTEO = ['estado_solicitud', 'id_residuo', 'upz'];

    /** Recibe el modelo Solicitud (lo inyecta Laravel) y se lo pasa a BaseRepository. */
    public function __construct(Solicitud $model)
    {
        parent::__construct($model);
    }

    /** SELECT * FROM t_solicitud WHERE id_ciudadano = ? ORDER BY fecha_reporte DESC, hora_reporte DESC; */
    public function porCiudadano(int $idCiudadano): Collection
    {
        return $this->query()
            ->with('residuo')
            ->where('id_ciudadano', $idCiudadano)
            ->orderByDesc('fecha_reporte')
            ->orderByDesc('hora_reporte')
            ->get();
    }

    /** SELECT * FROM t_solicitud WHERE estado_solicitud = ? ORDER BY fecha_reporte, hora_reporte; */
    public function porEstado(string $estado): Collection
    {
        return $this->query()
            ->with(['ciudadano', 'residuo'])
            ->where('estado_solicitud', $estado)
            ->orderBy('fecha_reporte')
            ->orderBy('hora_reporte')
            ->get();
    }

    /**
     * SELECT * FROM t_solicitud WHERE id_solicitud = ? LIMIT 1;
     * (más una consulta por relación: ciudadano, residuo, trámites con su empresa, evidencias y calificación)
     */
    public function findDetalle(int $idSolicitud): ?Solicitud
    {
        return $this->find($idSolicitud, [
            'ciudadano',
            'residuo',
            'tramites.empresa',
            'evidencias',
            'calificacion',
        ]);
    }

    /** UPDATE t_solicitud SET estado_solicitud = ? WHERE id_solicitud = ?; */
    public function cambiarEstado(int $idSolicitud, string $estado): Solicitud
    {
        return $this->update($idSolicitud, ['estado_solicitud' => $estado]);
    }

    /** La consulta de consultaReporte() con LIMIT ? OFFSET ? (más un COUNT(*) para el total de páginas). */
    public function paginarReporte(array $filtros, int $porPagina = 20): LengthAwarePaginator
    {
        return $this->consultaReporte($filtros)->paginate($porPagina);
    }

    /**
     * La consulta de consultaReporte() leída por bloques, para exportar sin
     * cargar todas las filas en memoria.
     */
    public function recorrerReporte(array $filtros): LazyCollection
    {
        // lazy() y no lazyById(): lazyById ordena por id y se perdería el orden por fecha y hora del reporte.
        return $this->consultaReporte($filtros)->lazy();
    }

    /** SELECT <columna>, COUNT(*) AS total FROM t_solicitud WHERE <filtros> GROUP BY <columna> ORDER BY <columna>; */
    public function contarPor(string $columna, array $filtros): array
    {
        // Lista blanca: el nombre de la columna va tal cual en el SQL, así que no se acepta cualquiera.
        if (! in_array($columna, self::COLUMNAS_CONTEO, true)) {
            throw new InvalidArgumentException("No se puede agrupar el reporte por la columna [{$columna}].");
        }

        return $this->filtrarReporte($filtros)
            ->select($columna)
            ->selectRaw('COUNT(*) AS total')
            ->groupBy($columna)
            ->orderBy($columna)
            ->pluck('total', $columna)
            ->map(fn (mixed $total): int => (int) $total)
            ->all();
    }

    /** SELECT AVG(c.puntuacion) FROM t_solicitud JOIN t_calificacion_servicio c ON ... WHERE <filtros>; */
    public function promedioCalificacion(array $filtros): ?float
    {
        $promedio = $this->filtrarReporte($filtros)
            ->join('t_calificacion_servicio', 't_calificacion_servicio.id_solicitud', '=', $this->model->qualifyColumn('id_solicitud'))
            ->avg('t_calificacion_servicio.puntuacion');

        return $promedio === null ? null : round((float) $promedio, 2);
    }

    /**
     * Consulta del reporte con sus relaciones y un orden fijo (fecha, hora e
     * id), para que la paginación y lazy() no repitan ni salten filas.
     *
     * SELECT * FROM t_solicitud WHERE <filtros> ORDER BY fecha_reporte, hora_reporte, id_solicitud;
     *
     * @param  array{estado: ?string, desde: string, hasta: string}  $filtros
     * @return Builder<Solicitud>
     */
    protected function consultaReporte(array $filtros): Builder
    {
        return $this->filtrarReporte($filtros)
            ->with([
                'ciudadano:id_ciudadano,nombre_ciudadano,apellido_ciudadano',
                'residuo:id_tipo_residuo,nombre_tipo_residuo',
                'tramites' => fn (HasMany $tramites) => $tramites->orderBy('id_tramite'),
                'tramites.empresa:id_empresas,nombre',
                'calificacion:id_calificacion,id_solicitud,puntuacion',
            ])
            ->orderBy('fecha_reporte')
            ->orderBy('hora_reporte')
            ->orderBy('id_solicitud');
    }

    /**
     * Solo los filtros del reporte (rango de fechas inclusivo y estado opcional).
     *
     * @param  array{estado: ?string, desde: string, hasta: string}  $filtros
     * @return Builder<Solicitud>
     */
    protected function filtrarReporte(array $filtros): Builder
    {
        return $this->query()
            ->whereBetween($this->model->qualifyColumn('fecha_reporte'), [$filtros['desde'], $filtros['hasta']])
            ->when(
                $filtros['estado'],
                fn (Builder $consulta, string $estado) => $consulta->where($this->model->qualifyColumn('estado_solicitud'), $estado)
            );
    }
}
