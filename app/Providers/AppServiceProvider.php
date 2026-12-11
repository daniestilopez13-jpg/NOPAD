<?php

namespace App\Providers;

use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Auth\Middleware\RedirectIfAuthenticated;
use Illuminate\Support\ServiceProvider;

/**
 * Configuración general de la aplicación al arrancar.
 *
 * Hoy solo define a dónde se redirige según haya o no sesión abierta. Los
 * repositorios se registran aparte, en RepositoryServiceProvider.
 */
class AppServiceProvider extends ServiceProvider
{
    /**
     * Registra servicios en el contenedor de Laravel. NOPAD no necesita
     * ninguno aquí.
     */
    public function register(): void
    {
        //
    }

    /**
     * Se ejecuta al arrancar la aplicación, después de registrar todo.
     */
    public function boot(): void
    {
        $this->configurarRedireccionesDeSesion();
    }

    /**
     * A dónde se envía a la persona según su sesión:
     *   - auth:ciudadano sin sesión abierta -> pantalla de login.
     *   - guest:ciudadano con sesión abierta (por ejemplo, entra a /login) -> panel.
     *
     * Usa las rutas nombradas 'login' y 'panel' de routes/web.php. Los
     * closures se evalúan solo cuando ocurre la redirección.
     */
    private function configurarRedireccionesDeSesion(): void
    {
        Authenticate::redirectUsing(fn () => route('login'));

        RedirectIfAuthenticated::redirectUsing(fn () => route('panel'));
    }
}
