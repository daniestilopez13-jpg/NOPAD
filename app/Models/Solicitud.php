<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Modelo de la tabla `t_solicitud`.
 *
 * @property int $id_solicitud
 * @property int $id_ciudadano
 * @property int $id_residuo
 * @property string $direccion
 * @property string $hora_reporte
 * @property string|null $descripcion Máximo 250 caracteres.
 * @property string|null $upz
 * @property string $prioridad baja | media | alta
 * @property string $estado_solicitud pendiente | en_proceso | atendida | cerrada | cancelada
 */
#[Table(name: 't_solicitud', key: 'id_solicitud', timestamps: false)]
#[Fillable([
    'id_ciudadano',
    'id_residuo',
    'fecha_reporte',
    'direccion',
    'hora_reporte',
    'descripcion',
    'upz',
    'fecha_cierre',
    'prioridad',
    'estado_solicitud',
])]
class Solicitud extends Model
{
    /**
     * Tipos con los que Laravel lee y guarda estas columnas (por ejemplo, las
     * fechas llegan como Carbon para poder usar ->format() en las vistas).
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fecha_reporte' => 'date',
            'fecha_cierre' => 'date',
        ];
    }

    /** SOLICITUD N : 1 CIUDADANO */
    public function ciudadano(): BelongsTo
    {
        return $this->belongsTo(Ciudadano::class, 'id_ciudadano', 'id_ciudadano');
    }

    /** SOLICITUD N : 1 RESIDUO (t_solicitud.id_residuo -> t_residuo.id_tipo_residuo) */
    public function residuo(): BelongsTo
    {
        return $this->belongsTo(Residuo::class, 'id_residuo', 'id_tipo_residuo');
    }

    /** SOLICITUD 1 : N TRÁMITE (puede haber más de uno si se reasigna) */
    public function tramites(): HasMany
    {
        return $this->hasMany(Tramite::class, 'id_solicitud', 'id_solicitud');
    }

    /** SOLICITUD 1 : N EVIDENCIAS DEL CIUDADANO */
    public function evidencias(): HasMany
    {
        return $this->hasMany(EvidenciasCiudadano::class, 'id_solicitud', 'id_solicitud');
    }

    /** SOLICITUD 1 : 1 CALIFICACIÓN (UNIQUE en t_calificacion_servicio) */
    public function calificacion(): HasOne
    {
        return $this->hasOne(CalificacionServicio::class, 'id_solicitud', 'id_solicitud');
    }
}
