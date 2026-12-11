<?php

namespace App\Http\Controllers;

use App\Http\Requests\CambiarEstadoTramiteRequest;
use App\Services\TramiteService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Trámites de la empresa (rutas con rol:operativo): ver los que están en curso,
 * abrir su detalle y cambiarles el estado.
 *
 * El id del operativo sale siempre de la sesión. Las reglas (solo un operativo
 * activo, pasos de estado permitidos) las revisa TramiteService; sus excepciones
 * se convierten solas en 403, 404 o en errores en la pantalla.
 */
class OperativoTramiteController extends Controller
{
    /** Recibe el Service de trámites. */
    public function __construct(private TramiteService $tramiteService) {}

    /**
     * GET /operativo/tramites
     *
     * Trámites vigentes (asignados o en ejecución) de las solicitudes en
     * proceso. La más antigua primero.
     */
    public function index(): View
    {
        return view('operativo.index', ['tramites' => $this->tramiteService->listarVigentes()]);
    }

    /**
     * GET /operativo/tramites/{id}
     *
     * Detalle del trámite con su solicitud y sus fotos. $vigente le dice a la
     * vista si muestra los botones de estado y el formulario de fotos.
     */
    public function show(int $id): View
    {
        $tramite = $this->tramiteService->obtener($id);

        return view('operativo.show', [
            'tramite' => $tramite,
            'solicitud' => $tramite->solicitud,
            'vigente' => in_array($tramite->estado_tramite, $this->estadosVigentes(), true),
        ]);
    }

    /**
     * PATCH /operativo/tramites/{id}/estado
     *
     * Cambia el estado con el operativo de la sesión y vuelve al detalle con un
     * mensaje según el estado nuevo. Un paso no permitido vuelve con el error.
     */
    public function cambiarEstado(CambiarEstadoTramiteRequest $request, int $id): RedirectResponse
    {
        $tramite = $this->tramiteService->cambiarEstado(
            $id,
            (int) $request->user('ciudadano')->id_ciudadano,
            $request->validated('estado_tramite'),
        );

        $estado = config('nopad.estado_tramite');

        return redirect()->route('operativo.tramites.show', $id)
            ->with('success', match ($tramite->estado_tramite) {
                $estado['en_ejecucion'] => 'El trámite quedó en ejecución.',
                $estado['finalizado'] => 'El trámite quedó finalizado.',
                $estado['cancelado'] => 'El trámite quedó cancelado.',
                default => 'El trámite se actualizó.',
            });
    }

    /**
     * Estados en los que el trámite sigue en curso (asignado o en ejecución).
     *
     * @return array<int, string>
     */
    private function estadosVigentes(): array
    {
        return [
            config('nopad.estado_tramite.asignado'),
            config('nopad.estado_tramite.en_ejecucion'),
        ];
    }
}
