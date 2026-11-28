<?php

namespace App\Repositories\Eloquent;

use App\Models\Solicitud;
use App\Repositories\Contracts\SolicitudRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;

/**
 * Repositorio de la tabla `t_solicitud`.
 *
 * @extends BaseRepository<Solicitud>
 */
class SolicitudRepository extends BaseRepository implements SolicitudRepositoryInterface
{
    public function __construct(Solicitud $model)
    {
        parent::__construct($model);
    }

    // SELECT * FROM t_solicitud WHERE id_ciudadano = ? ORDER BY fecha_reporte DESC, hora_reporte DESC;
    public function porCiudadano(int $idCiudadano): Collection
    {
        return $this->query()
            ->with('residuo')
            ->where('id_ciudadano', $idCiudadano)
            ->orderByDesc('fecha_reporte')
            ->orderByDesc('hora_reporte')
            ->get();
    }

    // SELECT * FROM t_solicitud WHERE estado_solicitud = ? ORDER BY fecha_reporte, hora_reporte;
    public function porEstado(string $estado): Collection
    {
        return $this->query()
            ->with(['ciudadano', 'residuo'])
            ->where('estado_solicitud', $estado)
            ->orderBy('fecha_reporte')
            ->orderBy('hora_reporte')
            ->get();
    }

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

    // UPDATE t_solicitud SET estado_solicitud = ? WHERE id_solicitud = ?;
    public function cambiarEstado(int $idSolicitud, string $estado): Solicitud
    {
        return $this->update($idSolicitud, ['estado_solicitud' => $estado]);
    }
}
