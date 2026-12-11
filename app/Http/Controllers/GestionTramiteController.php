<?php

namespace App\Http\Controllers;

use App\Http\Requests\AsignarTramiteRequest;
use App\Http\Requests\ReasignarTramiteRequest;
use App\Services\TramiteService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

/**
 * Trámites que crea y corrige el gestor (rutas con rol:gestor): asignar una
 * solicitud pendiente a una empresa y pasar un trámite vigente a otra empresa.
 *
 * El id del gestor sale siempre de la sesión. Las reglas las revisa
 * TramiteService; al terminar se vuelve siempre al detalle de la solicitud.
 */
class GestionTramiteController extends Controller
{
    /** Recibe el Service de trámites. */
    public function __construct(
        private TramiteService $tramiteService,
    ) {}

    /**
     * POST /gestion/solicitudes/{id}/tramites
     *
     * Asigna la solicitud a una empresa y vuelve al detalle con un mensaje.
     * Sin empresa elegida, el Service usa la empresa por defecto del tipo de residuo.
     */
    public function store(AsignarTramiteRequest $request, int $id): RedirectResponse
    {
        $datos = $request->validated();

        $this->tramiteService->asignar(
            $id,
            $this->idGestor($request),
            isset($datos['id_empresas']) ? (int) $datos['id_empresas'] : null,
            Arr::only($datos, ['observaciones', 'fecha_limite']),
        );

        return redirect()->route('gestion.solicitudes.show', $id)
            ->with('success', 'La solicitud quedó asignada a la empresa.');
    }

    /**
     * PUT /gestion/tramites/{id}
     *
     * Pasa el trámite vigente a otra empresa (vuelve a 'asignado') y regresa al
     * detalle de su solicitud con un mensaje.
     */
    public function update(ReasignarTramiteRequest $request, int $id): RedirectResponse
    {
        $tramite = $this->tramiteService->reasignar(
            $id,
            $this->idGestor($request),
            (int) $request->validated('id_empresas'),
            $request->validated('observaciones'),
        );

        return redirect()->route('gestion.solicitudes.show', $tramite->id_solicitud)
            ->with('success', 'El trámite pasó a la empresa nueva.');
    }

    /** Id del gestor de la sesión: nunca se toma de la URL ni del formulario. */
    private function idGestor(Request $request): int
    {
        return (int) $request->user('ciudadano')->id_ciudadano;
    }
}
