<?php

namespace App\Http\Controllers;

use App\Exports\ReporteSolicitudesExportador;
use App\Http\Requests\ReporteRequest;
use App\Models\Solicitud;
use App\Services\ReporteService;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Reporte de solicitudes (rutas con rol:gestor,administrador).
 *
 * Los filtros, el resumen y las filas los arma ReporteService; este
 * controller solo los entrega a la vista.
 */
class ReporteController extends Controller
{
    /** Recibe el Service del reporte. */
    public function __construct(private ReporteService $reporteService) {}

    /**
     * GET /reportes/solicitudes?estado=&desde=&hasta=
     *
     * Pantalla del reporte: filtros, resumen y una página de solicitudes.
     * Sin filtros muestra el mes en curso.
     */
    public function index(ReporteRequest $request): View
    {
        $filtros = $this->filtros($request);

        // appends: los enlaces Anterior/Siguiente conservan los filtros.
        // through: cada solicitud de la página se convierte en una fila del reporte.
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
     * GET /reportes/solicitudes/excel?estado=&desde=&hasta=
     *
     * Descarga todas las solicitudes del rango (no solo la página) en .xlsx.
     * Las filas se leen y se escriben una a una mientras se envía el archivo.
     */
    public function excel(ReporteRequest $request, ReporteSolicitudesExportador $exportador): StreamedResponse
    {
        $filtros = $this->filtros($request);

        return response()->streamDownload(
            fn () => $exportador->escribirXlsx(
                $this->reporteService->filas($filtros),
                $this->reporteService->encabezados(),
                'php://output',
            ),
            'reporte_solicitudes_'.now()->format('Ymd').'.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        );
    }

    /**
     * GET /reportes/solicitudes/pdf?estado=&desde=&hasta=
     *
     * Descarga el resumen y las solicitudes del rango en PDF (con un máximo de
     * filas; el documento avisa si quedaron solicitudes por fuera).
     */
    public function pdf(ReporteRequest $request, ReporteSolicitudesExportador $exportador): StreamedResponse
    {
        $filtros = $this->filtros($request);
        $resumen = $this->reporteService->resumen($filtros);

        return response()->streamDownload(
            fn () => $exportador->escribirPdf(
                $this->reporteService->filas($filtros),
                $this->reporteService->encabezados(),
                $resumen,
                $filtros,
                'php://output',
            ),
            'reporte_solicitudes_'.now()->format('Ymd').'.pdf',
            ['Content-Type' => 'application/pdf'],
        );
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
