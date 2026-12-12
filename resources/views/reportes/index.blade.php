{{--
    Reporte de solicitudes (GET /reportes/solicitudes). Gestor y administrador.
    Filtros por estado y rango de fechas, resumen por estado, residuo y UPZ,
    tabla paginada y enlaces para descargar el mismo reporte en Excel o PDF.
    Recibe: $filtros, $estados, $resumen, $encabezados y $pagina (filas ya armadas).
--}}
@extends('layouts.app')

@section('titulo', 'Reporte de solicitudes')

@section('contenido')
    @php
        $fecha = fn (string $valor) => \Illuminate\Support\Carbon::parse($valor)->format('d/m/Y');
        $promedio = $resumen['promedio_calificacion'];

        // Tablas del resumen: [título, valor => total].
        $bloques = [
            ['Por estado', $resumen['por_estado']],
            ['Por tipo de residuo', $resumen['por_residuo']],
            ['Por UPZ', $resumen['por_upz']],
        ];
    @endphp

    <section class="tarjeta">
        <h1>Reporte de solicitudes</h1>

        @if ($errors->any())
            <div class="alerta error">
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="GET" action="{{ route('reportes.solicitudes.index') }}">
            <div class="campo">
                <label for="estado">Estado</label>
                <select id="estado" name="estado">
                    <option value="">Todos</option>
                    @foreach ($estados as $opcion)
                        <option value="{{ $opcion }}" @selected(old('estado', $filtros['estado']) === $opcion)>{{ ucfirst(str_replace('_', ' ', $opcion)) }}</option>
                    @endforeach
                </select>
            </div>

            <div class="campo">
                <label for="desde">Desde</label>
                <input type="date" id="desde" name="desde" value="{{ old('desde', $filtros['desde']) }}">
            </div>

            <div class="campo">
                <label for="hasta">Hasta</label>
                <input type="date" id="hasta" name="hasta" value="{{ old('hasta', $filtros['hasta']) }}">
                <p class="ayuda">El rango puede ser de hasta {{ config('nopad.reporte_max_dias') }} días.</p>
            </div>

            <div class="acciones">
                <button type="submit" class="boton">Consultar</button>
                <a href="{{ route('reportes.solicitudes.index') }}" class="boton secundario">Mes en curso</a>
                <a href="{{ route('reportes.solicitudes.excel', array_filter($filtros)) }}" class="boton secundario">Descargar Excel</a>
                <a href="{{ route('reportes.solicitudes.pdf', array_filter($filtros)) }}" class="boton secundario">Descargar PDF</a>
            </div>
        </form>
        <h2>Resumen</h2>

        <p class="resumen">
            Del {{ $fecha($filtros['desde']) }} al {{ $fecha($filtros['hasta']) }}{{ $filtros['estado'] ? ', estado '.str_replace('_', ' ', $filtros['estado']) : '' }}.
        </p>

        <p>
            Total de solicitudes: <strong>{{ $resumen['total'] }}</strong><br>
            Calificación promedio: <strong>{{ $promedio === null ? 'Sin calificaciones' : number_format($promedio, 2, ',', '.').' de '.config('nopad.calificacion_max') }}</strong>
        </p>

        @foreach ($bloques as [$titulo, $conteo])
            <h3>{{ $titulo }}</h3>
            <div class="tabla-contenedor">
                <table class="tabla-responsiva">
                    <thead>
                        <tr>
                            @foreach ($conteo as $nombre => $total)
                                <th>{{ ucfirst($nombre) }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            @foreach ($conteo as $nombre => $total)
                                <td data-label="{{ ucfirst($nombre) }}">{{ $total }}</td>
                            @endforeach
                        </tr>
                    </tbody>
                </table>
            </div>
        @endforeach
        <h2>Solicitudes</h2>

        @if ($pagina->total() === 0)
            <p>No hay solicitudes en este rango.</p>
        @else
            <p class="resumen">{{ $pagina->total() }} {{ $pagina->total() === 1 ? 'solicitud' : 'solicitudes' }}, de la {{ $pagina->firstItem() }} a la {{ $pagina->lastItem() }}.</p>

            <div class="tabla-contenedor">
                <table class="tabla-responsiva">
                    <thead>
                        <tr>
                            @foreach ($encabezados as $encabezado)
                                <th>{{ $encabezado }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($pagina as $fila)
                            <tr>
                                @foreach ($fila as $indice => $valor)
                                    <td data-label="{{ $encabezados[$indice] }}">{{ $valor ?? '—' }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($pagina->hasPages())
                <nav class="acciones" aria-label="Páginas del reporte">
                    @if ($pagina->previousPageUrl())
                        <a href="{{ $pagina->previousPageUrl() }}" class="boton secundario pequeno">Anterior</a>
                    @endif
                    <span>Página {{ $pagina->currentPage() }} de {{ $pagina->lastPage() }}</span>
                    @if ($pagina->nextPageUrl())
                        <a href="{{ $pagina->nextPageUrl() }}" class="boton secundario pequeno">Siguiente</a>
                    @endif
                </nav>
            @endif
        @endif

        <div class="acciones">
            <a href="{{ route('panel') }}" class="boton secundario">Volver al panel</a>
        </div>
    </section>
@endsection
