<?php

use App\Http\Controllers\ErrorController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// Página de errores: aquí llegan las excepciones (ver bootstrap/app.php).
Route::get('/error/{codigo}', [ErrorController::class, 'mostrar'])
    ->whereNumber('codigo')
    ->name('error');

// Cualquier URL que no exista se atiende dentro del grupo web (con sesión) y termina en /error/404.
Route::fallback(fn () => abort(404));
