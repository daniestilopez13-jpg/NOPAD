<?php

namespace App\Http\Controllers;

use App\Http\Requests\CrearSolicitudRequest;
use App\Http\Requests\SolicitudRequest;
use App\Models\Residuo;
use App\Models\Solicitud;
use App\Services\EvidenciasCiudadanoService;
use App\Services\ResiduoService;
use App\Services\SolicitudService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Solicitudes del ciudadano que inició sesión (rutas con rol:ciudadano).
 *
 * El id del ciudadano sale siempre de la sesión, nunca del formulario.
 * Que la solicitud sea suya, que siga pendiente y demás reglas las revisan
 * los Services; sus excepciones se convierten solas en 403, 404 o en
 * errores dentro del formulario.
 */
class SolicitudController extends Controller
{
    /** Recibe los Services de solicitudes, tipos de residuo y fotos del ciudadano. */
    public function __construct(
        private SolicitudService $solicitudService,
        private ResiduoService $residuoService,
        private EvidenciasCiudadanoService $evidenciasService,
    ) {}

    /**
     * GET /solicitudes
     *
     * Las solicitudes del ciudadano de la sesión, las más recientes primero.
     */
    public function index(Request $request): View
    {
        $solicitudes = $this->solicitudService->listarPorCiudadano($this->idCiudadano($request));

        return view('solicitudes.index', compact('solicitudes'));
    }

    /**
     * GET /solicitudes/crear
     *
     * Formulario de solicitud nueva, con los tipos de residuo y las UPZ.
     */
    public function create(): View
    {
        return view('solicitudes.create', $this->datosFormulario());
    }

    /**
     * POST /solicitudes
     *
     * La solicitud y sus fotos se guardan juntas: si una foto falla, la
     * transacción deshace la solicitud y el Service borra los archivos escritos.
     */
    public function store(CrearSolicitudRequest $request): RedirectResponse
    {
        $idCiudadano = $this->idCiudadano($request);

        $solicitud = DB::transaction(function () use ($request, $idCiudadano): Solicitud {
            $solicitud = $this->solicitudService->registrar([
                ...$request->safe()->except('archivos'),
                'id_ciudadano' => $idCiudadano,
            ]);

            if ($request->hasFile('archivos')) {
                $this->evidenciasService->agregarVarias(
                    $solicitud->id_solicitud,
                    $idCiudadano,
                    $request->file('archivos'),
                );
            }

            return $solicitud;
        });

        return redirect()->route('solicitudes.show', $solicitud->id_solicitud)
            ->with('success', 'Tu solicitud quedó registrada.');
    }

    /**
     * GET /solicitudes/{id}
     *
     * Detalle de una solicitud propia (403 si es de otro ciudadano). Lleva el
     * máximo de fotos y el peso ya guardado para avisar en el navegador antes
     * de subir más.
     */
    public function show(Request $request, int $id): View
    {
        $solicitud = $this->solicitudService->obtenerDelCiudadano($id, $this->idCiudadano($request));

        return view('solicitudes.show', [
            'solicitud' => $solicitud,
            'maxFotos' => config('nopad.evidencias_ciudadano_max_fotos'),
            'bytesGuardados' => $this->evidenciasService->bytesGuardados($id),
        ]);
    }

    /**
     * GET /solicitudes/{id}/editar
     *
     * Formulario para editar una solicitud propia. Que siga pendiente se revisa
     * al guardar.
     */
    public function edit(Request $request, int $id): View
    {
        $solicitud = $this->solicitudService->obtenerDelCiudadano($id, $this->idCiudadano($request));

        return view('solicitudes.edit', [
            'solicitud' => $solicitud,
            ...$this->datosFormulario(),
        ]);
    }

    /**
     * PUT /solicitudes/{id}
     *
     * Guarda los cambios (solo si es propia y sigue pendiente) y vuelve al
     * detalle con un mensaje.
     */
    public function update(SolicitudRequest $request, int $id): RedirectResponse
    {
        $this->solicitudService->actualizarDelCiudadano($id, $this->idCiudadano($request), $request->validated());

        return redirect()->route('solicitudes.show', $id)
            ->with('success', 'La solicitud quedó actualizada.');
    }

    /**
     * DELETE /solicitudes/{id} (borrado lógico: queda cancelada).
     *
     * Solo si es propia y sigue pendiente; vuelve al listado con un mensaje.
     */
    public function destroy(Request $request, int $id): RedirectResponse
    {
        $this->solicitudService->cancelar($id, $this->idCiudadano($request));

        return redirect()->route('solicitudes.index')
            ->with('success', 'La solicitud quedó cancelada.');
    }

    /**
     * Listas de los formularios de crear y editar.
     *
     * @return array{residuos: Collection<int, Residuo>, upzs: array<int, string>}
     */
    private function datosFormulario(): array
    {
        return [
            'residuos' => $this->residuoService->listar(),
            'upzs' => config('nopad.upz_chapinero'),
        ];
    }

    /** Id del ciudadano de la sesión: nunca se toma de la URL ni del formulario. */
    private function idCiudadano(Request $request): int
    {
        return (int) $request->user('ciudadano')->id_ciudadano;
    }
}
