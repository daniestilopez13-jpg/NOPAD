<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Modelo de la tabla `t_evidencias_ciudadano` (fotos que adjunta el ciudadano).
 *
 * @property int    $id_evidencias
 * @property int    $id_solicitud
 * @property string $tipo_archivo
 * @property string $ruta_archivo
 */
#[Table(name: 't_evidencias_ciudadano', key: 'id_evidencias', timestamps: false)]
#[Fillable([
    'id_solicitud',
    'tipo_archivo',
    'fecha_evidencia',
    'ruta_archivo',
])]
class EvidenciasCiudadano extends Model
{
    protected function casts(): array
    {
        return [
            'fecha_evidencia' => 'date',
        ];
    }

    /** EVIDENCIA N : 1 SOLICITUD */
    public function solicitud(): BelongsTo
    {
        return $this->belongsTo(Solicitud::class, 'id_solicitud', 'id_solicitud');
    }
}
