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
            <div class="tabla-contenedor">
                <table>
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Fecha</th>
                            <th>Tipo</th>
                            <th>Dirección</th>
                            <th>Prioridad</th>
                            <th>Estado</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($solicitudes as $solicitud)
                            <tr>
                                <td>{{ $solicitud->id_solicitud }}</td>
                                <td>{{ $solicitud->fecha_reporte->format('d/m/Y') }}</td>
                                <td>{{ $solicitud->residuo?->nombre_tipo_residuo }}</td>
                                <td>{{ $solicitud->direccion }}</td>
                                <td><span class="etiqueta {{ $solicitud->prioridad }}">{{ $solicitud->prioridad }}</span></td>
                                <td><span class="etiqueta {{ $solicitud->estado_solicitud }}">{{ str_replace('_', ' ', $solicitud->estado_solicitud) }}</span></td>
                                <td><a href="{{ route('solicitudes.show', $solicitud->id_solicitud) }}">Ver</a></td>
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
