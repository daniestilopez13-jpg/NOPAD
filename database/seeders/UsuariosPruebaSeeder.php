<?php

namespace Database\Seeders;

use App\Services\CiudadanoService;
use Illuminate\Database\Seeder;
use Illuminate\Validation\ValidationException;

/**
 * Usuarios de prueba para entrar con cada rol sin crearlos a mano.
 *
 *   php artisan db:seed                               (lo llama DatabaseSeeder)
 *   php artisan db:seed --class=UsuariosPruebaSeeder  (solo este)
 *
 * | Rol           | Email                     | Contraseña              |
 * |---------------|---------------------------|-------------------------|
 * | gestor        | gestor@prueba.com         | GestorPrueba2026        |
 * | administrador | administrador@prueba.com  | AdministradorPrueba2026 |
 * | operativo     | operativo@prueba.com      | OperativoPrueba2026     |
 *
 * Se puede correr varias veces: si el email ya existe, ese usuario se deja como
 * está (no se cambia su rol ni su contraseña). Crea los usuarios con
 * CiudadanoService::registrar, que valida y cifra la contraseña. En producción
 * no hace nada.
 */
class UsuariosPruebaSeeder extends Seeder
{
    /**
     * @var array<int, array{rol: string, nombre: string, email: string, contrasena: string}>
     */
    public const USUARIOS = [
        ['rol' => 'gestor', 'nombre' => 'Gestor', 'email' => 'gestor@prueba.com', 'contrasena' => 'GestorPrueba2026'],
        ['rol' => 'administrador', 'nombre' => 'Administrador', 'email' => 'administrador@prueba.com', 'contrasena' => 'AdministradorPrueba2026'],
        ['rol' => 'operativo', 'nombre' => 'Operativo', 'email' => 'operativo@prueba.com', 'contrasena' => 'OperativoPrueba2026'],
    ];

    /**
     * @throws ValidationException Si el Service rechaza un usuario por otro motivo que el email repetido.
     */
    public function run(CiudadanoService $ciudadanos): void
    {
        if (app()->isProduction()) {
            $this->command?->warn('UsuariosPruebaSeeder no se ejecuta en producción.');

            return;
        }

        foreach (self::USUARIOS as $usuario) {
            try {
                $creado = $ciudadanos->registrar([
                    'id_rol' => config("nopad.rol_{$usuario['rol']}_id"),
                    'nombre_ciudadano' => $usuario['nombre'],
                    'apellido_ciudadano' => 'Prueba',
                    'email_ciudadano' => $usuario['email'],
                    'contrasena_ciudadano' => $usuario['contrasena'],
                ]);

                $this->command?->info("{$usuario['email']} ({$usuario['rol']}): creado (id {$creado->id_ciudadano}).");
            } catch (ValidationException $e) {
                // Solo se omite si el ÚNICO problema es que el email ya existe.
                if (array_keys($e->errors()) !== ['email_ciudadano']) {
                    throw $e;
                }

                $this->command?->line("{$usuario['email']} ({$usuario['rol']}): ya existía, no se modifica.");
            }
        }
    }
}
