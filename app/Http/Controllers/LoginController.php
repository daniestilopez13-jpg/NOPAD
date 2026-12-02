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
    public function __construct(
        private LoginService $loginService,
    ) {}

    /**
     * GET /login
     */
    public function create(): View
    {
        return view('auth.login');
    }

    /**
     * POST /login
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
     */
    public function destroy(): RedirectResponse
    {
        $this->loginService->logout();

        return redirect()->route('login')->with('success', 'Cerraste sesión.');
    }
}
