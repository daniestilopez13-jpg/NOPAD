<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Modelo de la tabla `t_evidencias_tramite` (fotos .jpg que sube la empresa).
 *
 * @property int $id_evidencia_tramite
 * @property int $id_tramite
 * @property string $tipo_archivo
 * @property string $ruta_archivo
 * @property string|null $descripcion Máximo 250 caracteres.
 */
#[Table(name: 't_evidencias_tramite', key: 'id_evidencia_tramite', timestamps: false)]
#[Fillable([
    'id_tramite',
    'tipo_archivo',
    'ruta_archivo',
    'fecha_evidencia',
    'descripcion',
])]
class EvidenciasTramite extends Model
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
            'fecha_evidencia' => 'date',
        ];
    }

    /** EVIDENCIA N : 1 TRÁMITE */
    public function tramite(): BelongsTo
    {
        return $this->belongsTo(Tramite::class, 'id_tramite', 'id_tramite');
    }
}
