@extends('layouts.app')

@section('titulo', 'Bandeja del gestor')

@section('contenido')
    <section class="tarjeta">
        <h1>Solicitudes</h1>

        @error('estado')
            <p class="alerta error">{{ $message }}</p>
        @enderror

        {{-- Una pestaña por estado; la activa se ve como botón lleno. --}}
        <nav class="acciones" aria-label="Filtrar por estado">
            @foreach ($estados as $opcion)
                <a href="{{ route('gestion.solicitudes.index', ['estado' => $opcion]) }}"
                   class="boton {{ $opcion === $estado ? '' : 'secundario' }}"
                   @if ($opcion === $estado) aria-current="page" @endif>
                    {{ ucfirst(str_replace('_', ' ', $opcion)) }}
                </a>
            @endforeach
        </nav>

        <h2>{{ ucfirst(str_replace('_', ' ', $estado)) }} ({{ $solicitudes->count() }})</h2>

        @if ($solicitudes->isEmpty())
            <p>No hay solicitudes en este estado.</p>
        @else
            <div class="tabla-contenedor">
                <table>
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Reporte</th>
                            <th>Ciudadano</th>
                            <th>Tipo</th>
                            <th>UPZ</th>
                            <th>Prioridad</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($solicitudes as $solicitud)
                            <tr>
                                <td>{{ $solicitud->id_solicitud }}</td>
                                <td>{{ $solicitud->fecha_reporte->format('d/m/Y') }} {{ substr($solicitud->hora_reporte, 0, 5) }}</td>
                                <td>{{ $solicitud->ciudadano?->nombre_ciudadano }} {{ $solicitud->ciudadano?->apellido_ciudadano }}</td>
                                <td>{{ $solicitud->residuo?->nombre_tipo_residuo }}</td>
                                <td>{{ $solicitud->upz ?? 'Sin UPZ' }}</td>
                                <td><span class="etiqueta {{ $solicitud->prioridad }}">{{ $solicitud->prioridad }}</span></td>
                                <td><a href="{{ route('gestion.solicitudes.show', $solicitud->id_solicitud) }}">Ver</a></td>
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
