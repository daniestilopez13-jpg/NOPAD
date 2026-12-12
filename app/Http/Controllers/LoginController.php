<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Services\LoginService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Inicio y cierre de sesión (guard 'ciudadano').
 *
 * Los errores de LoginService (credenciales incorrectas, cuenta inactiva,
 * demasiados intentos) son ValidationException: Laravel vuelve solo al
 * formulario con el mensaje en $errors.
 */
class LoginController extends Controller
{
    /** Recibe el Service de inicio de sesión. */
    public function __construct(
        private LoginService $loginService,
    ) {}

    /**
     * GET /login
     *
     * Formulario de inicio de sesión.
     */
    public function create(): View
    {
        return view('auth.login');
    }

    /**
     * POST /login
     *
     * Abre la sesión y lleva a la página que la persona quería ver antes de
     * que le pidieran entrar (intended), o al panel.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $ciudadano = $this->loginService->login(
            $request->validated('email_ciudadano'),
            $request->validated('contrasena_ciudadano'),
            $request->ip(),
        );

        return redirect()->intended(route('panel'))
            ->with('success', "Bienvenido, {$ciudadano->nombre_ciudadano}.");
    }

    /**
     * POST /logout
     *
     * Cierra la sesión y vuelve al login con un mensaje.
     */
    public function destroy(): RedirectResponse
    {
        $this->loginService->logout();

        return redirect()->route('login')->with('success', 'Cerraste sesión.');
    }
}
