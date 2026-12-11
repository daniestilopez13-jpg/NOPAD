<?php

namespace App\Http\Controllers;

use App\Http\Requests\CalificacionRequest;
use App\Services\CalificacionServicioService;
use Illuminate\Http\RedirectResponse;

/**
 * Calificación del servicio de una solicitud cerrada (rutas con rol:ciudadano).
 *
 * El formulario está dentro del detalle de la solicitud (solicitudes.show);
 * la calificación ya hecha también se muestra ahí.
 *
 * El id del ciudadano sale siempre de la sesión, nunca del formulario.
 * Que la solicitud sea suya, esté cerrada y no esté calificada ya lo revisa
 * el Service; sus excepciones se convierten solas en 403, 404 o en errores
 * dentro del formulario.
 */
class CalificacionController extends Controller
{
    /** Recibe el Service de calificaciones. */
    public function __construct(
        private CalificacionServicioService $calificacionService,
    ) {}

    /**
     * POST /solicitudes/{id}/calificacion
     *
     * Guarda la calificación y vuelve al detalle de la solicitud con un mensaje.
     */
    public function store(CalificacionRequest $request, int $id): RedirectResponse
    {
        $this->calificacionService->calificar(
            $id,
            (int) $request->user('ciudadano')->id_ciudadano,
            $request->validated(),
        );

        return redirect()->route('solicitudes.show', $id)
            ->with('success', 'Gracias por calificar el servicio.');
    }
}
