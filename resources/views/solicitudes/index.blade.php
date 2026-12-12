{{--
    Solicitudes del ciudadano de la sesión (GET /solicitudes), las más
    recientes primero. Solo ciudadano. Recibe: $solicitudes.
--}}
@extends('layouts.app')

@section('titulo', 'Mis solicitudes')

@section('contenido')
    <section class="tarjeta">
        <div class="encabezado">
            <h1>Mis solicitudes</h1>
            <a href="{{ route('solicitudes.create') }}" class="boton">Nueva solicitud</a>
        </div>

        @if ($solicitudes->isEmpty())
            <p>Aún no tienes solicitudes. Crea la primera con el botón “Nueva solicitud”.</p>
        @else
            <p class="resumen">Tienes {{ $solicitudes->count() }} {{ $solicitudes->count() === 1 ? 'solicitud' : 'solicitudes' }}.</p>

            <div class="tabla-contenedor">
                <table class="tabla-responsiva">
                    <thead>
                        <tr>
                            <th>N.º de solicitud</th>
                            <th>Fecha</th>
                            <th>Tipo</th>
                            <th>Dirección</th>
                            <th>Prioridad</th>
                            <th>Estado</th>
                            <th><span class="sr-only">Acciones</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($solicitudes as $solicitud)
                            <tr>
                                <td data-label="N.º de solicitud">{{ $solicitud->id_solicitud }}</td>
                                <td data-label="Fecha">{{ $solicitud->fecha_reporte->format('d/m/Y') }}</td>
                                <td data-label="Tipo">{{ $solicitud->residuo?->nombre_tipo_residuo }}</td>
                                <td data-label="Dirección">{{ $solicitud->direccion }}</td>
                                <td data-label="Prioridad"><span class="etiqueta {{ $solicitud->prioridad }}">{{ $solicitud->prioridad }}</span></td>
                                <td data-label="Estado"><span class="etiqueta {{ $solicitud->estado_solicitud }}">{{ str_replace('_', ' ', $solicitud->estado_solicitud) }}</span></td>
                                <td data-label=""><a href="{{ route('solicitudes.show', $solicitud->id_solicitud) }}">Ver detalle</a></td>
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
