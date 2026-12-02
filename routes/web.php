<?php

use App\Http\Controllers\ErrorController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\PanelController;
use App\Http\Controllers\RegistroController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// Solo sin sesión abierta. Con sesión, guest:ciudadano manda al panel.
Route::middleware('guest:ciudadano')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');

    Route::get('/registro', [RegistroController::class, 'create'])->name('registro.create');
    Route::post('/registro', [RegistroController::class, 'store'])->name('registro.store');
});

// Solo con sesión abierta. Sin sesión, auth:ciudadano manda al login.
Route::middleware('auth:ciudadano')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/panel', [PanelController::class, 'index'])->name('panel');
});

// Página de errores: aquí llegan las excepciones (ver bootstrap/app.php).
Route::get('/error/{codigo}', [ErrorController::class, 'mostrar'])
    ->whereNumber('codigo')
    ->name('error');

// Cualquier URL que no exista se atiende dentro del grupo web (con sesión) y termina en /error/404.
Route::fallback(fn () => abort(404));
