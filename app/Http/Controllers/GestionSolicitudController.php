<?php

namespace App\Http\Controllers;

use App\Http\Requests\FiltroSolicitudesRequest;
use App\Services\SolicitudService;
use App\Services\TramiteService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Bandeja del gestor (rutas con rol:gestor): ver las solicitudes de todos los
 * ciudadanos por estado, abrir su detalle, cerrarlas y cancelarlas.
 *
 * El id del gestor sale siempre de la sesión. Las reglas (solo un gestor activo,
 * solo se cierra una solicitud atendida con trámite finalizado, solo se cancela
 * una pendiente) las revisan los Services; sus excepciones se convierten solas
 * en 403, 404 o en errores en la pantalla.
 */
class GestionSolicitudController extends Controller
{
    /** Recibe los Services de solicitudes y de trámites. */
    public function __construct(
        private SolicitudService $solicitudService,
        private TramiteService $tramiteService,
    ) {}

    /**
     * GET /gestion/solicitudes?estado=pendiente
     *
     * Bandeja con las solicitudes del estado elegido (pendientes si no se
     * elige), de la más antigua a la más reciente.
     */
    public function index(FiltroSolicitudesRequest $request): View
    {
        $estado = $request->estado();

        return view('gestion.index', [
            'estado' => $estado,
            'estados' => array_values(config('nopad.estado_solicitud')),
            'solicitudes' => $this->solicitudService->listarPorEstado($estado),
        ]);
    }

    /**
     * GET /gestion/solicitudes/{id}
     *
     * Las empresas solo se buscan cuando hay algo que asignar (solicitud
     * pendiente) o reasignar (trámite vigente). Las fotos de la empresa son
     * las del último trámite y solo las ve el gestor (antes de cerrar).
     */
    public function show(int $id): View
    {
        $solicitud = $this->solicitudService->obtener($id);

        $ultimoTramite = $solicitud->tramites->sortByDesc('fecha_creacion')->first();

        $tramiteVigente = $solicitud->tramites
            ->whereIn('estado_tramite', [
                config('nopad.estado_tramite.asignado'),
                config('nopad.estado_tramite.en_ejecucion'),
            ])
            ->sortByDesc('fecha_creacion')
            ->first();

        $pendiente = $solicitud->estado_solicitud === config('nopad.estado_solicitud.pendiente');

        return view('gestion.show', [
            'solicitud' => $solicitud,
            'tramiteVigente' => $tramiteVigente,
            'ultimoTramite' => $ultimoTramite,
            'fotosEmpresa' => $ultimoTramite !== null
                ? $this->tramiteService->obtener((int) $ultimoTramite->id_tramite)->evidencias
                : new Collection,
            'empresas' => ($pendiente || $tramiteVigente !== null)
                ? $this->tramiteService->empresasDisponibles($id)
                : new Collection,
        ]);
    }

    /**
     * PATCH /gestion/solicitudes/{id}/cerrar
     *
     * Cierra la solicitud y vuelve a su detalle con un mensaje. Si no se puede
     * (no está atendida o el trámite no está finalizado), vuelve con el error.
     */
    public function cerrar(Request $request, int $id): RedirectResponse
    {
        $this->solicitudService->cerrar($id, $this->idGestor($request));

        return redirect()->route('gestion.solicitudes.show', $id)
            ->with('success', 'La solicitud quedó cerrada.');
    }

    /**
     * DELETE /gestion/solicitudes/{id} (borrado lógico: queda cancelada).
     *
     * Solo una solicitud pendiente; vuelve a la bandeja con un mensaje.
     */
    public function destroy(Request $request, int $id): RedirectResponse
    {
        $this->solicitudService->cancelar($id, $this->idGestor($request));

        return redirect()->route('gestion.solicitudes.index')
            ->with('success', "La solicitud #{$id} quedó cancelada.");
    }

    /** Id del gestor de la sesión: nunca se toma de la URL ni del formulario. */
    private function idGestor(Request $request): int
    {
        return (int) $request->user('ciudadano')->id_ciudadano;
    }
}
