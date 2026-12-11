<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Página única de errores (GET /error/{codigo}).
 *
 * bootstrap/app.php envía aquí cualquier excepción de una petición web.
 * En los errores 5xx NUNCA se muestra el mensaje real de la excepción:
 * solo el texto genérico y una referencia que se puede buscar en el log.
 */
class ErrorController extends Controller
{
    /** @var array<int, array{titulo: string, mensaje: string}> */
    private const ERRORES = [
        400 => ['titulo' => 'Solicitud incorrecta', 'mensaje' => 'La solicitud no se pudo procesar. Revisa los datos e inténtalo de nuevo.'],
        401 => ['titulo' => 'No autenticado', 'mensaje' => 'Debes iniciar sesión para continuar.'],
        403 => ['titulo' => 'Acceso denegado', 'mensaje' => 'No tienes permiso para realizar esta acción.'],
        404 => ['titulo' => 'Página no encontrada', 'mensaje' => 'La página que buscas no existe o fue movida.'],
        405 => ['titulo' => 'Método no permitido', 'mensaje' => 'Esta dirección no admite esa acción.'],
        409 => ['titulo' => 'Conflicto', 'mensaje' => 'La acción entra en conflicto con el estado actual del registro.'],
        419 => ['titulo' => 'Sesión expirada', 'mensaje' => 'Tu sesión o el formulario expiró. Vuelve a cargar la página e inténtalo de nuevo.'],
        429 => ['titulo' => 'Demasiados intentos', 'mensaje' => 'Hiciste demasiadas peticiones seguidas. Espera un momento e inténtalo de nuevo.'],
        500 => ['titulo' => 'Error del servidor', 'mensaje' => 'Ocurrió un problema inesperado. Ya quedó registrado.'],
        502 => ['titulo' => 'Puerta de enlace incorrecta', 'mensaje' => 'El servidor recibió una respuesta no válida. Inténtalo más tarde.'],
        503 => ['titulo' => 'Servicio no disponible', 'mensaje' => 'El sistema está en mantenimiento o sobrecargado. Inténtalo más tarde.'],
        504 => ['titulo' => 'Tiempo de espera agotado', 'mensaje' => 'El servidor tardó demasiado en responder. Inténtalo más tarde.'],
    ];

    /**
     * Código que se muestra: el mismo si está en la tabla; un 4xx desconocido
     * se muestra como 400, un 5xx desconocido como 500 y cualquier otro número, como 404.
     */
    public static function normalizar(int $codigo): int
    {
        return match (true) {
            array_key_exists($codigo, self::ERRORES) => $codigo,
            $codigo >= 400 && $codigo < 500 => 400,
            $codigo >= 500 && $codigo < 600 => 500,
            default => 404,
        };
    }

    /**
     * GET /error/{codigo}
     *
     * Muestra la página de error con el título y el mensaje del código, la
     * referencia del log (solo en 5xx) y un enlace para volver. Responde con
     * ese mismo código HTTP.
     */
    public function mostrar(Request $request, int $codigo): Response
    {
        $codigo = self::normalizar($codigo);
        $error = self::ERRORES[$codigo];
        $es5xx = $codigo >= 500;

        // Datos que deja bootstrap/app.php en la sesión (solo duran esta petición).
        $mensaje = $es5xx
            ? $error['mensaje']
            : $request->session()->get('mensaje_error', $error['mensaje']);

        return response()->view('errors.error', [
            'codigo' => $codigo,
            'titulo' => $error['titulo'],
            'mensaje' => $mensaje,
            'referencia' => $es5xx ? $request->session()->get('referencia') : null,
            'volver' => $request->session()->get('volver', url('/')),
            'es5xx' => $es5xx,
        ], $codigo);
    }
}
