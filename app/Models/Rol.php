<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Modelo de la tabla `t_rol` (1 ciudadano, 2 gestor, 3 administrador, 4 operativo).
 *
 * @property int $id_rol
 * @property string $nombre_rol
 * @property string|null $descripcion_rol
 * @property int $estado_rol 1 = activo, 0 = inactivo.
 */
#[Table(name: 't_rol', key: 'id_rol', timestamps: false)]
#[Fillable([
    'nombre_rol',
    'descripcion_rol',
    'estado_rol',
])]
class Rol extends Model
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
            'estado_rol' => 'integer',
        ];
    }

    /** ROL 1 : N CIUDADANO */
    public function ciudadanos(): HasMany
    {
        return $this->hasMany(Ciudadano::class, 'id_rol', 'id_rol');
    }
}
