<?php

namespace App\Http\Controllers;

use App\Http\Requests\EvidenciaTramiteRequest;
use App\Services\EvidenciasTramiteService;
use Illuminate\Http\RedirectResponse;

/**
 * Fotos que la empresa sube a un trámite (rutas con rol:operativo).
 * El rol, la fecha y el guardado del archivo los revisa EvidenciasTramiteService.
 */
class OperativoEvidenciaController extends Controller
{
    /** Recibe el Service de las fotos del trámite. */
    public function __construct(
        private EvidenciasTramiteService $evidenciasService,
    ) {}

    /**
     * POST /operativo/tramites/{id}/evidencias
     *
     * Guarda la foto con el operativo de la sesión y vuelve al detalle del
     * trámite con un mensaje.
     */
    public function store(EvidenciaTramiteRequest $request, int $id): RedirectResponse
    {
        $this->evidenciasService->agregar(
            $id,
            (int) $request->user('ciudadano')->id_ciudadano,
            $request->file('archivo'),
            $request->validated('descripcion'),
            $request->validated('fecha_evidencia'),
        );

        return redirect()->route('operativo.tramites.show', $id)
            ->with('success', 'Se agregó la foto al trámite.');
    }
}
