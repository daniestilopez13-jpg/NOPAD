<?php

namespace App\Services;

use App\Models\Solicitud;
use App\Repositories\Contracts\ResiduoRepositoryInterface;
use App\Repositories\Contracts\SolicitudRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\LazyCollection;
use Illuminate\Validation\ValidationException;

/**
 * Reglas de negocio del reporte de solicitudes (gestor y administrador).
 *
 *   - Rango por defecto: del primer día del mes de la fecha final hasta esa
 *     fecha; la fecha final por defecto es hoy.
 *   - El rango no puede superar config('nopad.reporte_max_dias') días,
 *     contando la fecha inicial y la final.
 *   - El reporte no incluye el email ni el teléfono del ciudadano.
 *   - Este Service no produce archivos ni respuestas HTTP: entrega filtros,
 *     resumen, página y filas para que otros los muestren o exporten.
 */
class ReporteService
{
    /** Texto para las solicitudes sin UPZ. */
    private const SIN_UPZ = 'Sin UPZ';

    /** Recibe los repositorios de solicitudes y de tipos de residuo. */
    public function __construct(
        private SolicitudRepositoryInterface $solicitudes,
        private ResiduoRepositoryInterface $residuos,
    ) {}

    /**
     * Completa los filtros con sus valores por defecto y valida el rango.
     *
     * @param  array{estado?: ?string, desde?: ?string, hasta?: ?string}  $entrada  datos ya validados por el Form Request.
     * @return array{estado: ?string, desde: string, hasta: string} fechas Y-m-d.
     *
     * @throws ValidationException Si la fecha final es anterior a la inicial o el rango es muy largo.
     */
    public function filtros(array $entrada): array
    {
        $hasta = filled($entrada['hasta'] ?? null) ? Carbon::parse($entrada['hasta'])->startOfDay() : Carbon::today();
        $desde = filled($entrada['desde'] ?? null) ? Carbon::parse($entrada['desde'])->startOfDay() : $hasta->copy()->startOfMonth();

        if ($hasta->lt($desde)) {
            throw ValidationException::withMessages([
                'hasta' => 'La fecha final debe ser igual o posterior a la inicial.',
            ]);
        }

        $maximoDias = (int) config('nopad.reporte_max_dias');

        // diffInDays no cuenta el primer día: del 1 al 1 da 0, pero el rango tiene 1 día.
        if ((int) $desde->diffInDays($hasta) + 1 > $maximoDias) {
            throw ValidationException::withMessages([
                'hasta' => "El rango del reporte no puede superar {$maximoDias} días.",
            ]);
        }

        return [
            'estado' => filled($entrada['estado'] ?? null) ? $entrada['estado'] : null,
            'desde' => $desde->toDateString(),
            'hasta' => $hasta->toDateString(),
        ];
    }

    /**
     * Totales del reporte. Cada lista trae todos los valores conocidos (en el
     * orden de config o de la tabla de residuos), con 0 donde no hay solicitudes.
     *
     * @param  array{estado: ?string, desde: string, hasta: string}  $filtros
     * @return array{
     *     total: int,
     *     por_estado: array<string, int>,
     *     por_residuo: array<string, int>,
     *     por_upz: array<string, int>,
     *     promedio_calificacion: ?float
     * }
     */
    public function resumen(array $filtros): array
    {
        $porEstado = $this->completar(
            $this->solicitudes->contarPor('estado_solicitud', $filtros),
            array_values(config('nopad.estado_solicitud')),
            fn (string $estado): string => $this->sinGuionBajo($estado),
        );

        $nombresResiduo = $this->residuos->all()->pluck('nombre_tipo_residuo', 'id_tipo_residuo')->all();
        $porResiduo = $this->completar(
            $this->solicitudes->contarPor('id_residuo', $filtros),
            array_keys($nombresResiduo),
            fn (int|string $idResiduo): string => $nombresResiduo[$idResiduo] ?? "Residuo #{$idResiduo}",
        );

        $porUpz = $this->completar(
            $this->solicitudes->contarPor('upz', $filtros),
            config('nopad.upz_chapinero'),
            fn (string $upz): string => $upz === '' ? self::SIN_UPZ : $upz,
        );

        return [
            'total' => array_sum($porEstado),
            'por_estado' => $porEstado,
            'por_residuo' => $porResiduo,
            'por_upz' => $porUpz,
            'promedio_calificacion' => $this->solicitudes->promedioCalificacion($filtros),
        ];
    }

    /**
     * Página de solicitudes para la pantalla del reporte.
     *
     * @param  array{estado: ?string, desde: string, hasta: string}  $filtros
     * @return LengthAwarePaginator<int, Solicitud>
     */
    public function paginar(array $filtros): LengthAwarePaginator
    {
        return $this->solicitudes->paginarReporte($filtros, (int) config('nopad.reporte_por_pagina'));
    }

    /**
     * Títulos de las columnas, en el mismo orden que fila().
     *
     * @return list<string>
     */
    public function encabezados(): array
    {
        return [
            'N.º de solicitud',
            'Fecha',
            'Hora',
            'Ciudadano',
            'Tipo de residuo',
            'UPZ',
            'Dirección',
            'Prioridad',
            'Estado',
            'Empresa (último trámite)',
            'Estado del trámite',
            'Fecha de cierre',
            'Calificación',
        ];
    }

    /**
     * Una solicitud como fila del reporte (sin email ni teléfono). Los datos
     * van sin escapar; lo vacío va como null.
     *
     * @return list<int|string|null>
     */
    public function fila(Solicitud $solicitud): array
    {
        // El repositorio carga los trámites ordenados por id_tramite: el último es el más reciente.
        $ultimoTramite = $solicitud->tramites->last();

        return [
            (int) $solicitud->id_solicitud,
            $solicitud->fecha_reporte->format('d/m/Y'),
            substr($solicitud->hora_reporte, 0, 5),
            trim($solicitud->ciudadano?->nombre_ciudadano.' '.$solicitud->ciudadano?->apellido_ciudadano),
            $solicitud->residuo?->nombre_tipo_residuo,
            filled($solicitud->upz) ? $solicitud->upz : self::SIN_UPZ,
            $solicitud->direccion,
            $solicitud->prioridad,
            $this->sinGuionBajo($solicitud->estado_solicitud),
            $ultimoTramite?->empresa?->nombre,
            $ultimoTramite ? $this->sinGuionBajo($ultimoTramite->estado_tramite) : null,
            $solicitud->fecha_cierre?->format('d/m/Y'),
            $solicitud->calificacion ? (int) $solicitud->calificacion->puntuacion : null,
        ];
    }

    /**
     * Todas las filas del reporte, una a una, para exportarlas.
     *
     * @param  array{estado: ?string, desde: string, hasta: string}  $filtros
     * @return LazyCollection<int, list<int|string|null>>
     */
    public function filas(array $filtros): LazyCollection
    {
        return $this->solicitudes->recorrerReporte($filtros)
            ->map(fn (Solicitud $solicitud): array => $this->fila($solicitud));
    }

    /**
     * Pone el conteo de cada valor conocido (0 si no hay) en su orden, y
     * agrega al final los valores del conteo que no estaban en la lista.
     *
     * @param  array<int|string, int>  $conteo  valor => total, como lo da contarPor().
     * @param  array<int, int|string>  $conocidos  valores en el orden en que se muestran.
     * @param  callable(int|string): string  $nombre  texto que se muestra para cada valor.
     * @return array<string, int>
     */
    private function completar(array $conteo, array $conocidos, callable $nombre): array
    {
        $resultado = [];

        foreach ($conocidos as $valor) {
            $resultado[$nombre($valor)] = $conteo[$valor] ?? 0;
            unset($conteo[$valor]);
        }

        foreach ($conteo as $valor => $total) {
            $resultado[$nombre($valor)] = $total;
        }

        return $resultado;
    }

    /** Estado legible para el reporte: "en_proceso" se muestra "en proceso". */
    private function sinGuionBajo(string $valor): string
    {
        return str_replace('_', ' ', $valor);
    }
}
