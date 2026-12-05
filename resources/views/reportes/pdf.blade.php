{{-- Reporte de solicitudes en PDF (dompdf). Sin layout ni enlaces: solo texto y tablas simples. --}}
@php
    $fecha = fn (string $valor) => \Illuminate\Support\Carbon::parse($valor)->format('d/m/Y');
    $promedio = $resumen['promedio_calificacion'];
    $bloques = [
        'Por estado' => $resumen['por_estado'],
        'Por tipo de residuo' => $resumen['por_residuo'],
        'Por UPZ' => $resumen['por_upz'],
    ];
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Reporte de solicitudes</title>
    <style>
        @page { margin: 24px 28px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 8px; color: #1f2d1f; }
        h1 { margin: 0 0 4px; font-size: 15px; color: #0f2a1c; }
        h2 { margin: 12px 0 4px; font-size: 11px; }
        p { margin: 0 0 6px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
        th, td { padding: 3px 4px; border: 1px solid #a9b9a9; text-align: left; vertical-align: top; }
        th { background: #e3f2e4; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        .aviso { padding: 4px 6px; border: 1px solid #b26a00; background: #fff4e0; }
    </style>
</head>
<body>
    <h1>Reporte de solicitudes</h1>
    <p>Del {{ $fecha($filtros['desde']) }} al {{ $fecha($filtros['hasta']) }}{{ $filtros['estado'] ? ', estado '.str_replace('_', ' ', $filtros['estado']) : '' }}. Generado el {{ now()->format('d/m/Y H:i') }}.</p>
    <p>
        Total de solicitudes: {{ $resumen['total'] }}<br>
        Calificación promedio: {{ $promedio === null ? 'Sin calificaciones' : number_format($promedio, 2, ',', '.').' de '.config('nopad.calificacion_max') }}
    </p>

    @foreach ($bloques as $titulo => $conteo)
        <h2>{{ $titulo }}</h2>
        <table>
            <tr>
                @foreach ($conteo as $nombre => $total)
                    <th>{{ ucfirst($nombre) }}</th>
                @endforeach
            </tr>
            <tr>
                @foreach ($conteo as $total)
                    <td>{{ $total }}</td>
                @endforeach
            </tr>
        </table>
    @endforeach

    <h2>Solicitudes</h2>

    @if ($recortado)
        <p class="aviso">Se muestran las primeras {{ $maximo }} de {{ $resumen['total'] }} solicitudes. Descarga el Excel para verlas todas.</p>
    @endif

    @if ($filas === [])
        <p>No hay solicitudes en este rango.</p>
    @else
        <table>
            <thead>
                <tr>
                    @foreach ($encabezados as $encabezado)
                        <th>{{ $encabezado }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($filas as $fila)
                    <tr>
                        @foreach ($fila as $valor)
                            <td>{{ $valor ?? '—' }}</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</body>
</html>
