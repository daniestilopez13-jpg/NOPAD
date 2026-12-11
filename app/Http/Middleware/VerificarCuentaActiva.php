<?php

namespace App\Http\Middleware;

use App\Services\LoginService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Deja pasar solo a las cuentas activas.
 *
 *   ->middleware(['auth:ciudadano', 'activa'])
 *
 * Regla de negocio: una cuenta que el administrador inactiva no puede seguir
 * usando el sistema, aunque tuviera la sesión abierta. El guard vuelve a leer
 * la cuenta de la base de datos en cada petición, así que el cambio se nota
 * en el siguiente clic: se cierra la sesión y se vuelve al login con el mismo
 * aviso que da el login a una cuenta inactiva.
 *
 * Va después de auth:ciudadano y antes de rol, para que una cuenta inactiva
 * termine en el login y no en la página 403.
 */
class VerificarCuentaActiva
{
    /** Recibe LoginService, que cierra la sesión de la cuenta inactiva. */
    public function __construct(
        private LoginService $loginService,
    ) {}

    /**
     * Revisa en cada petición que la cuenta de la sesión siga activa.
     *
     * @param  Closure(Request): (Response)  $next
     * @return Response La respuesta de la ruta, o la redirección al login si la cuenta está inactiva.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $cuenta = $request->user('ciudadano');

        if ($cuenta !== null && (int) $cuenta->estado_ciudadano !== config('nopad.estado_activo')) {
            $this->loginService->logout();

            return redirect()->route('login')->withErrors([
                'email_ciudadano' => 'Tu cuenta está inactiva. Comunícate con el administrador.',
            ]);
        }

        return $next($request);
    }
}
