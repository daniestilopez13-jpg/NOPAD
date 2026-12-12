<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Seeder por defecto de NOPAD.
 *
 *   php artisan db:seed
 *
 * Los roles, residuos, empresas y demás datos iniciales los carga
 * database/scripts/script_nopad_1_tablas.sql, que debe ejecutarse antes. Aquí
 * solo se agregan los usuarios de prueba.
 */
class DatabaseSeeder extends Seeder
{
    /**
     * Crea los usuarios de prueba. Se puede correr varias veces y en producción
     * no crea nada (lo controla UsuariosPruebaSeeder).
     */
    public function run(): void
    {
        $this->call(UsuariosPruebaSeeder::class);
    }
}
