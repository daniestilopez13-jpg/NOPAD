<?php

namespace App\Http\Middleware;

use App\Models\Ciudadano;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Deja pasar solo a los roles indicados en la ruta.
 *
 *   ->middleware('rol:administrador')
 *   ->middleware('rol:gestor,administrador')   (cualquiera de los dos)
 *
 * Va siempre después de auth:ciudadano. Sin permiso lanza AuthorizationException,
 * que bootstrap/app.php convierte en la página /error/403 con este mensaje.
 */
class VerificarRol
{
    /**
     * Deja seguir la petición si la cuenta de la sesión tiene alguno de los
     * roles de la ruta; si no hay sesión o el rol no está, la detiene.
     *
     * @param  Closure(Request): (Response)  $next
     * @param  string  ...$roles  Nombres de rol: ciudadano, gestor, administrador, operativo.
     * @return Response La respuesta de la ruta.
     *
     * @throws AuthorizationException Si la cuenta no tiene ninguno de los roles.
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $ciudadano = $request->user('ciudadano');

        if (! $ciudadano instanceof Ciudadano || ! $ciudadano->tieneRol(...$roles)) {
            throw new AuthorizationException('No tienes permiso para entrar a esta sección.');
        }

        return $next($request);
    }
}
