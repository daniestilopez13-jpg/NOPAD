<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Modelo de la tabla `t_empresas_recolectoras`.
 *
 * @property int         $id_empresas
 * @property int         $id_tipo_residuo
 * @property string      $nombre
 * @property string|null $telefono
 * @property string|null $correo
 * @property string      $nit
 */
#[Table(name: 't_empresas_recolectoras', key: 'id_empresas', timestamps: false)]
#[Fillable([
    'id_tipo_residuo',
    'nombre',
    'telefono',
    'correo',
    'nit',
])]
class EmpresaRecolectora extends Model
{
    /** EMPRESA N : 1 RESIDUO */
    public function residuo(): BelongsTo
    {
        return $this->belongsTo(Residuo::class, 'id_tipo_residuo', 'id_tipo_residuo');
    }

    /** EMPRESA 1 : N TRÁMITE */
    public function tramites(): HasMany
    {
        return $this->hasMany(Tramite::class, 'id_empresas', 'id_empresas');
    }
}
