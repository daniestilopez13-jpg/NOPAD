<?php

use App\Http\Controllers\ErrorController;
use App\Http\Middleware\VerificarCuentaActiva;
use App\Http\Middleware\VerificarRol;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Permisos por rol: ->middleware('rol:gestor,administrador').
        // Cuenta activa en cada petición con sesión: ->middleware(['auth:ciudadano', 'activa']).
        $middleware->alias([
            'rol' => VerificarRol::class,
            'activa' => VerificarCuentaActiva::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Al volver al formulario con errores, las contraseñas no se guardan en la sesión.
        $exceptions->dontFlash([
            'contrasena_ciudadano',
            'contrasena_ciudadano_confirmation',
        ]);

        // Las peticiones a api/* o que piden JSON reciben el error en JSON, no la página de error.
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Toda excepción de una petición web termina en GET /error/{codigo}.
        $exceptions->render(function (Throwable $e, Request $request) {
            // Se dejan pasar (Laravel las resuelve): errores de validación (vuelven al
            // formulario con $errors), falta de sesión (redirige al login), respuestas
            // ya armadas, peticiones JSON y la propia página de error (evita bucles).
            if ($e instanceof ValidationException
                || $e instanceof AuthenticationException
                || $e instanceof HttpResponseException
                || $request->expectsJson()
                || $request->is('api/*')
                || $request->routeIs('error')) {
                return null;
            }

            // La petición superó post_max_size: PHP descartó todo el cuerpo (textos, token
            // y fotos) y la sesión todavía no está abierta, así que no se puede usar
            // withErrors(). Se vuelve al formulario (solo si es del propio sitio) con
            // ?fotos=pesadas, y la vista muestra el aviso.
            if ($e instanceof PostTooLargeException) {
                $referer = (string) $request->headers->get('referer');
                $formulario = Str::startsWith($referer, $request->getSchemeAndHttpHost().'/')
                    && ! Str::contains($referer, '/error/')
                    ? Str::before(Str::before($referer, '#'), '?')
                    : url('/');

                return redirect()->to($formulario.'?fotos=pesadas');
            }

            // Laravel ya convirtió ModelNotFound en 404, AuthorizationException en 403,
            // token CSRF vencido en 419, etc. Lo demás es un error inesperado: 500.
            $codigo = ErrorController::normalizar(
                $e instanceof HttpExceptionInterface ? $e->getStatusCode() : 500,
            );

            // Solo se vuelve a una URL del propio sitio y que no sea otra página de error.
            $anterior = url()->previous(url('/'));
            $volver = Str::startsWith($anterior, $request->getSchemeAndHttpHost())
                && ! Str::contains($anterior, '/error/')
                ? $anterior
                : url('/');

            $datos = ['volver' => $volver];

            if ($codigo >= 500) {
                // El mensaje real solo va al log; a la persona se le muestra una referencia.
                $referencia = Str::upper(Str::random(8));

                Log::error("Error {$codigo} [{$referencia}] ".$e::class.': '.$e->getMessage(), [
                    'url' => $request->fullUrl(),
                    'exception' => $e,
                ]);

                $datos['referencia'] = $referencia;
            } elseif ($codigo === 403
                && $e->getMessage() !== ''
                && $e->getMessage() !== 'This action is unauthorized.') {
                // Mensaje en español de las reglas de los Services (AuthorizationException).
                $datos['mensaje_error'] = $e->getMessage();
            }

            return redirect()->route('error', $codigo)->with($datos);
        });
    })->create();
