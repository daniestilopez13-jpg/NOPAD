<?php

namespace App\Providers;

use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Auth\Middleware\RedirectIfAuthenticated;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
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
     * Las rutas nombradas 'login' y 'panel' se crean al hacer los controllers.
     * Los closures se evalúan solo cuando ocurre la redirección.
     */
    private function configurarRedireccionesDeSesion(): void
    {
        Authenticate::redirectUsing(fn () => route('login'));

        RedirectIfAuthenticated::redirectUsing(fn () => route('panel'));
    }
}
