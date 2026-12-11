<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Modelo de la tabla `t_calificacion_servicio` (una por solicitud).
 *
 * @property int $id_calificacion
 * @property int $id_solicitud
 * @property int $puntuacion De 1 a 5.
 * @property string|null $comentario
 */
#[Table(name: 't_calificacion_servicio', key: 'id_calificacion', timestamps: false)]
#[Fillable([
    'id_solicitud',
    'puntuacion',
    'comentario',
    'fecha_calificacion',
])]
class CalificacionServicio extends Model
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
            'puntuacion' => 'integer',
            'fecha_calificacion' => 'date',
        ];
    }

    /** CALIFICACIÓN 1 : 1 SOLICITUD */
    public function solicitud(): BelongsTo
    {
        return $this->belongsTo(Solicitud::class, 'id_solicitud', 'id_solicitud');
    }
}
