<?php

namespace App\Repositories\Contracts;

use App\Models\Solicitud;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\LazyCollection;
use InvalidArgumentException;

/**
 * Contrato del repositorio de la tabla `t_solicitud`.
 *
 * @extends BaseRepositoryInterface<Solicitud>
 */
interface SolicitudRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * Solicitudes de un ciudadano, las más recientes primero.
     *
     * @return Collection<int, Solicitud>
     */
    public function porCiudadano(int $idCiudadano): Collection;

    /**
     * Solicitudes en un estado, de la más antigua a la más reciente
     * (orden de creación).
     *
     * @return Collection<int, Solicitud>
     */
    public function porEstado(string $estado): Collection;

    /**
     * Una solicitud con su ciudadano, residuo, trámites (con empresa),
     * evidencias y calificación.
     */
    public function findDetalle(int $idSolicitud): ?Solicitud;

    /** Cambia solo `estado_solicitud`. */
    public function cambiarEstado(int $idSolicitud, string $estado): Solicitud;

    /**
     * Página del reporte de solicitudes, ordenada por fecha, hora e id.
     * El ciudadano se carga sin email ni teléfono.
     *
     * @param  array{estado: ?string, desde: string, hasta: string}  $filtros  fechas Y-m-d, ya validadas.
     * @return LengthAwarePaginator<int, Solicitud>
     */
    public function paginarReporte(array $filtros, int $porPagina = 20): LengthAwarePaginator;

    /**
     * Todas las solicitudes del reporte, por bloques, para exportarlas sin
     * cargarlas todas en memoria. Mismo orden y relaciones que paginarReporte().
     *
     * @param  array{estado: ?string, desde: string, hasta: string}  $filtros
     * @return LazyCollection<int, Solicitud>
     */
    public function recorrerReporte(array $filtros): LazyCollection;

    /**
     * Cuántas solicitudes filtradas hay por cada valor de la columna
     * (GROUP BY). Una UPZ vacía queda con la clave ''.
     *
     * @param  string  $columna  estado_solicitud | id_residuo | upz
     * @param  array{estado: ?string, desde: string, hasta: string}  $filtros
     * @return array<int|string, int>
     *
     * @throws InvalidArgumentException si la columna no está permitida.
     */
    public function contarPor(string $columna, array $filtros): array;

    /**
     * Promedio de puntuación (2 decimales) de las solicitudes filtradas que
     * tienen calificación; null si ninguna tiene.
     *
     * @param  array{estado: ?string, desde: string, hasta: string}  $filtros
     */
    public function promedioCalificacion(array $filtros): ?float;
}
