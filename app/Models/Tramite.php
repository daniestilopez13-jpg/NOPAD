<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Modelo de la tabla `t_tramite`. El plazo máximo (fecha_limite) es de 36 horas
 * desde fecha_creacion.
 *
 * @property int $id_tramite
 * @property int $id_solicitud
 * @property int $id_empresas
 * @property string|null $observaciones
 * @property string $estado_tramite asignado | en_ejecucion | finalizado | cancelado
 */
#[Table(name: 't_tramite', key: 'id_tramite', timestamps: false)]
#[Fillable([
    'id_solicitud',
    'id_empresas',
    'observaciones',
    'fecha_creacion',
    'fecha_limite',
    'estado_tramite',
])]
class Tramite extends Model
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
            'fecha_creacion' => 'datetime',
            'fecha_limite' => 'datetime',
        ];
    }

    /** TRÁMITE N : 1 SOLICITUD */
    public function solicitud(): BelongsTo
    {
        return $this->belongsTo(Solicitud::class, 'id_solicitud', 'id_solicitud');
    }

    /** TRÁMITE N : 1 EMPRESA RECOLECTORA */
    public function empresa(): BelongsTo
    {
        return $this->belongsTo(EmpresaRecolectora::class, 'id_empresas', 'id_empresas');
    }

    /** TRÁMITE 1 : N EVIDENCIAS DE LA EMPRESA */
    public function evidencias(): HasMany
    {
        return $this->hasMany(EvidenciasTramite::class, 'id_tramite', 'id_tramite');
    }
}
