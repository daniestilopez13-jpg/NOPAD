<?php

namespace App\Http\Controllers;

/**
 * Base de todos los controllers de NOPAD.
 *
 * Los controllers son delgados: reciben la petición ya validada por un Form
 * Request, llaman a un Service (que aplica las reglas de negocio) y devuelven
 * una vista, una redirección con mensaje o una descarga. No consultan la base
 * de datos directamente.
 */
abstract class Controller
{
    //
}
