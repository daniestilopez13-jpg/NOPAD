<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReporteRequest;
use App\Models\Solicitud;
use App\Services\ReporteService;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Reporte de solicitudes (rutas con rol:gestor,administrador).
 *
 * Los filtros, el resumen y las filas los arma ReporteService; este
 * controller solo los entrega a la vista.
 */
class ReporteController extends Controller
{
    public function __construct(private ReporteService $reporteService) {}

    /**
     * GET /reportes/solicitudes?estado=&desde=&hasta=
     */
    public function index(ReporteRequest $request): View
    {
        $filtros = $this->filtros($request);

        $pagina = $this->reporteService->paginar($filtros)
            ->appends(array_filter($filtros))
            ->through(fn (Solicitud $solicitud): array => $this->reporteService->fila($solicitud));

        return view('reportes.index', [
            'filtros' => $filtros,
            'estados' => array_values(config('nopad.estado_solicitud')),
            'resumen' => $this->reporteService->resumen($filtros),
            'encabezados' => $this->reporteService->encabezados(),
            'pagina' => $pagina,
        ]);
    }

    /**
     * Filtros completos del reporte. Si el rango no es válido vuelve al
     * reporte sin filtros con el error (nunca a la misma URL).
     *
     * @return array{estado: ?string, desde: string, hasta: string}
     *
     * @throws ValidationException
     */
    private function filtros(ReporteRequest $request): array
    {
        try {
            return $this->reporteService->filtros($request->validated());
        } catch (ValidationException $e) {
            throw $e->redirectTo(route('reportes.solicitudes.index'));
        }
    }
}
