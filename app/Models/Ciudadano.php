<?php

namespace App\Models;

use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Modelo de la tabla `t_ciudadano`. También es el usuario que inicia sesión
 * (guard 'ciudadano'); su rol decide qué puede hacer.
 *
 * @property int         $id_ciudadano
 * @property int         $id_rol
 * @property string      $nombre_ciudadano
 * @property string      $apellido_ciudadano
 * @property string|null $telefono_ciudadano
 * @property string      $email_ciudadano
 * @property string      $contrasena_ciudadano
 * @property int         $estado_ciudadano     1 = activo, 0 = inactivo.
 */
#[Table(name: 't_ciudadano', key: 'id_ciudadano', timestamps: false)]
#[Fillable([
    'id_rol',
    'nombre_ciudadano',
    'apellido_ciudadano',
    'telefono_ciudadano',
    'email_ciudadano',
    'contrasena_ciudadano',
    'estado_ciudadano',
])]
// Nunca se incluye el hash de la contraseña al convertir el modelo a array/JSON.
#[Hidden(['contrasena_ciudadano'])]
class Ciudadano extends Model implements AuthenticatableContract
{
    use Authenticatable;

    /** La contraseña no está en `password`, sino en `contrasena_ciudadano`. */
    public function getAuthPasswordName(): string
    {
        return 'contrasena_ciudadano';
    }

    /** t_ciudadano no tiene `remember_token`: se desactiva "recordarme". */
    public function getRememberTokenName(): string
    {
        return '';
    }

    protected function casts(): array
    {
        return [
            // Al asignar la contraseña en texto plano se guarda cifrada con bcrypt.
            'contrasena_ciudadano' => 'hashed',
            'estado_ciudadano' => 'integer',
            'fecha_registro' => 'datetime',
        ];
    }

    /** CIUDADANO N : 1 ROL */
    public function rol(): BelongsTo
    {
        return $this->belongsTo(Rol::class, 'id_rol', 'id_rol');
    }

    /** CIUDADANO 1 : N SOLICITUD */
    public function solicitudes(): HasMany
    {
        return $this->hasMany(Solicitud::class, 'id_ciudadano', 'id_ciudadano');
    }
}
