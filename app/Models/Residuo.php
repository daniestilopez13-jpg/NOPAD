<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Modelo de la tabla `t_residuo`. Solo hay dos tipos: Ordinarios y Especiales.
 *
 * @property int         $id_tipo_residuo
 * @property string      $nombre_tipo_residuo
 * @property string|null $descripcion
 */
#[Table(name: 't_residuo', key: 'id_tipo_residuo', timestamps: false)]
#[Fillable([
    'nombre_tipo_residuo',
    'descripcion',
])]
class Residuo extends Model
{
    /** RESIDUO 1 : N EMPRESA RECOLECTORA */
    public function empresas(): HasMany
    {
        return $this->hasMany(EmpresaRecolectora::class, 'id_tipo_residuo', 'id_tipo_residuo');
    }

    /** RESIDUO 1 : N SOLICITUD (t_solicitud.id_residuo) */
    public function solicitudes(): HasMany
    {
        return $this->hasMany(Solicitud::class, 'id_residuo', 'id_tipo_residuo');
    }
}
