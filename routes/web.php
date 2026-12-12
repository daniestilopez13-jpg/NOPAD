<?php

use App\Http\Controllers\AdminCiudadanoController;
use App\Http\Controllers\CalificacionController;
use App\Http\Controllers\ErrorController;
use App\Http\Controllers\EvidenciaCiudadanoController;
use App\Http\Controllers\GestionSolicitudController;
use App\Http\Controllers\GestionTramiteController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\OperativoEvidenciaController;
use App\Http\Controllers\OperativoTramiteController;
use App\Http\Controllers\PanelController;
use App\Http\Controllers\RegistroController;
use App\Http\Controllers\ReporteController;
use App\Http\Controllers\SolicitudController;
use Illuminate\Support\Facades\Route;

// Portada pública: la ve cualquiera, con o sin sesión.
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

// Con o sin sesión: GET /logout no cierra nada, solo avisa. Va fuera del grupo de
// abajo para que auth:ciudadano no lo guarde como la página a la que volver tras el login.
Route::get('/logout', [LoginController::class, 'avisarLogout'])->name('logout.aviso');

// Solo con sesión abierta. Sin sesión, auth:ciudadano manda al login; con la
// cuenta inactivada, activa cierra la sesión y también manda al login.
Route::middleware(['auth:ciudadano', 'activa'])->group(function () {
    // Cerrar sesión: cualquier rol.
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    // Panel: cualquier rol; las tarjetas cambian según el rol (ver panel/index.blade.php).
    Route::get('/panel', [PanelController::class, 'index'])->name('panel');

    // Solicitudes del ciudadano (cada uno solo ve y maneja las suyas).
    Route::middleware('rol:ciudadano')->prefix('solicitudes')->name('solicitudes.')->group(function () {
        Route::get('/', [SolicitudController::class, 'index'])->name('index');
        Route::get('/crear', [SolicitudController::class, 'create'])->name('create');
        Route::post('/', [SolicitudController::class, 'store'])->name('store');
        Route::get('/{id}', [SolicitudController::class, 'show'])->whereNumber('id')->name('show');
        Route::get('/{id}/editar', [SolicitudController::class, 'edit'])->whereNumber('id')->name('edit');
        Route::put('/{id}', [SolicitudController::class, 'update'])->whereNumber('id')->name('update');
        Route::delete('/{id}', [SolicitudController::class, 'destroy'])->whereNumber('id')->name('destroy');
        Route::post('/{id}/evidencias', [EvidenciaCiudadanoController::class, 'store'])
            ->whereNumber('id')
            ->name('evidencias.store');
        Route::post('/{id}/calificacion', [CalificacionController::class, 'store'])
            ->whereNumber('id')
            ->name('calificacion.store');
    });

    // Bandeja del gestor: solicitudes de todos los ciudadanos y sus trámites.
    Route::middleware('rol:gestor')->prefix('gestion')->name('gestion.')->group(function () {
        Route::get('/solicitudes', [GestionSolicitudController::class, 'index'])->name('solicitudes.index');
        Route::get('/solicitudes/{id}', [GestionSolicitudController::class, 'show'])
            ->whereNumber('id')
            ->name('solicitudes.show');
        Route::patch('/solicitudes/{id}/cerrar', [GestionSolicitudController::class, 'cerrar'])
            ->whereNumber('id')
            ->name('solicitudes.cerrar');
        Route::delete('/solicitudes/{id}', [GestionSolicitudController::class, 'destroy'])
            ->whereNumber('id')
            ->name('solicitudes.destroy');

        Route::post('/solicitudes/{id}/tramites', [GestionTramiteController::class, 'store'])
            ->whereNumber('id')
            ->name('tramites.store');
        Route::put('/tramites/{id}', [GestionTramiteController::class, 'update'])
            ->whereNumber('id')
            ->name('tramites.update');
    });

    // Trámites de la empresa: el operativo cambia su estado y sube fotos.
    Route::middleware('rol:operativo')->prefix('operativo')->name('operativo.')->group(function () {
        Route::get('/tramites', [OperativoTramiteController::class, 'index'])->name('tramites.index');
        Route::get('/tramites/{id}', [OperativoTramiteController::class, 'show'])
            ->whereNumber('id')
            ->name('tramites.show');
        Route::patch('/tramites/{id}/estado', [OperativoTramiteController::class, 'cambiarEstado'])
            ->whereNumber('id')
            ->name('tramites.estado');
        Route::post('/tramites/{id}/evidencias', [OperativoEvidenciaController::class, 'store'])
            ->whereNumber('id')
            ->name('tramites.evidencias.store');
    });

    // Cuentas que gestiona el administrador: listar, crear gestor u operativo, activar e inactivar.
    Route::middleware('rol:administrador')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/ciudadanos', [AdminCiudadanoController::class, 'index'])->name('ciudadanos.index');
        Route::get('/ciudadanos/crear', [AdminCiudadanoController::class, 'create'])->name('ciudadanos.create');
        Route::post('/ciudadanos', [AdminCiudadanoController::class, 'store'])->name('ciudadanos.store');
        Route::patch('/ciudadanos/{id}/activar', [AdminCiudadanoController::class, 'activar'])
            ->whereNumber('id')
            ->name('ciudadanos.activar');
        Route::delete('/ciudadanos/{id}', [AdminCiudadanoController::class, 'destroy'])
            ->whereNumber('id')
            ->name('ciudadanos.destroy');
    });

    // Reporte de solicitudes: lo ven el gestor y el administrador.
    Route::middleware('rol:gestor,administrador')->prefix('reportes')->name('reportes.')->group(function () {
        Route::get('/solicitudes', [ReporteController::class, 'index'])->name('solicitudes.index');
        Route::get('/solicitudes/excel', [ReporteController::class, 'excel'])->name('solicitudes.excel');
        Route::get('/solicitudes/pdf', [ReporteController::class, 'pdf'])->name('solicitudes.pdf');
    });
});

// Página de errores: aquí llegan las excepciones (ver bootstrap/app.php).
Route::get('/error/{codigo}', [ErrorController::class, 'mostrar'])
    ->whereNumber('codigo')
    ->name('error');

// Cualquier URL que no exista se atiende dentro del grupo web (con sesión) y termina en /error/404.
Route::fallback(fn () => abort(404));
