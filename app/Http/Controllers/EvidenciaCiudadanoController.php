<?php

namespace App\Http\Controllers;

use App\Http\Requests\EvidenciaCiudadanoRequest;
use App\Services\EvidenciasCiudadanoService;
use Illuminate\Http\RedirectResponse;

/**
 * Fotos que el ciudadano agrega desde el detalle de su solicitud.
 * Dueño, máximo de fotos y peso acumulado los revisa EvidenciasCiudadanoService.
 */
class EvidenciaCiudadanoController extends Controller
{
    public function __construct(
        private EvidenciasCiudadanoService $evidenciasService,
    ) {}

    /**
     * POST /solicitudes/{id}/evidencias
     */
    public function store(EvidenciaCiudadanoRequest $request, int $id): RedirectResponse
    {
        $fotos = $this->evidenciasService->agregarVarias(
            $id,
            (int) $request->user('ciudadano')->id_ciudadano,
            $request->file('archivos'),
            $request->validated('fecha_evidencia'),
        );

        return redirect()->route('solicitudes.show', $id)
            ->with('success', $fotos->count() === 1 ? 'Se agregó la foto.' : "Se agregaron {$fotos->count()} fotos.");
    }
}
