{{--
    Bandeja del gestor (GET /gestion/solicitudes?estado=...). Solo rol gestor.
    Una pestaña por estado y la tabla de solicitudes de ese estado, la más
    antigua primero. Recibe: $estado (el elegido), $estados (todos) y
    $solicitudes. Un estado inválido vuelve aquí con el error en 'estado'.
--}}
@extends('layouts.app')

@section('titulo', 'Bandeja del gestor')

@section('contenido')
    @php
        // Nombre de cada estado en singular y en plural (pestañas y resumen).
        $nombres = [
            'pendiente' => ['pendiente', 'pendientes'],
            'en_proceso' => ['en proceso', 'en proceso'],
            'atendida' => ['atendida', 'atendidas'],
            'cerrada' => ['cerrada', 'cerradas'],
            'cancelada' => ['cancelada', 'canceladas'],
        ];
        $nombre = fn (string $valor, bool $plural) => $nombres[$valor][$plural ? 1 : 0] ?? str_replace('_', ' ', $valor);
        $total = $solicitudes->count();
    @endphp

    <section class="tarjeta">
        <h1>Bandeja del gestor</h1>

        @error('estado')
            <p class="alerta error">{{ $message }}</p>
        @enderror

        <nav aria-label="Filtrar por estado">
            <ul class="pestanas">
                @foreach ($estados as $opcion)
                    <li>
                        <a href="{{ route('gestion.solicitudes.index', ['estado' => $opcion]) }}" class="pestana"@if ($opcion === $estado) aria-current="page"@endif>{{ ucfirst($nombre($opcion, true)) }}</a>
                    </li>
                @endforeach
            </ul>
        </nav>

        @if ($total === 0)
            <p>No hay solicitudes {{ $nombre($estado, true) }}.</p>
        @else
            <p class="resumen">{{ $total }} {{ $total === 1 ? 'solicitud' : 'solicitudes' }} {{ $nombre($estado, $total !== 1) }}.</p>

            <div class="tabla-contenedor">
                <table class="tabla-responsiva">
                    <thead>
                        <tr>
                            <th>N.º de solicitud</th>
                            <th>Reporte</th>
                            <th>Ciudadano</th>
                            <th>Tipo</th>
                            <th>UPZ</th>
                            <th>Prioridad</th>
                            <th><span class="sr-only">Acciones</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($solicitudes as $solicitud)
                            <tr>
                                <td data-label="N.º de solicitud">{{ $solicitud->id_solicitud }}</td>
                                <td data-label="Reporte">{{ $solicitud->fecha_reporte->format('d/m/Y') }} {{ substr($solicitud->hora_reporte, 0, 5) }}</td>
                                <td data-label="Ciudadano">{{ $solicitud->ciudadano?->nombre_ciudadano }} {{ $solicitud->ciudadano?->apellido_ciudadano }}</td>
                                <td data-label="Tipo">{{ $solicitud->residuo?->nombre_tipo_residuo }}</td>
                                <td data-label="UPZ">{{ $solicitud->upz ?? 'Sin UPZ' }}</td>
                                <td data-label="Prioridad"><span class="etiqueta {{ $solicitud->prioridad }}">{{ $solicitud->prioridad }}</span></td>
                                <td data-label=""><a href="{{ route('gestion.solicitudes.show', $solicitud->id_solicitud) }}">Ver detalle</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        <div class="acciones">
            <a href="{{ route('panel') }}" class="boton secundario">Volver al panel</a>
        </div>
    </section>
@endsection
