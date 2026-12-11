{{--
    Bandeja del operativo (GET /operativo/tramites). Solo rol operativo.
    Trámites asignados o en ejecución de las solicitudes en proceso, la más
    antigua primero. Recibe $tramites, cada uno con su solicitud (y residuo) y
    su empresa ya cargados, para no hacer una consulta por fila.
--}}
@extends('layouts.app')

@section('titulo', 'Trámites en curso')

@section('contenido')
    <section class="tarjeta">
        <h1>Trámites en curso</h1>

        <p>Trámites asignados o en ejecución. Los más antiguos van primero.</p>

        @if ($tramites->isEmpty())
            <p>No hay trámites en curso.</p>
        @else
            <div class="tabla-contenedor">
                <table class="tabla-responsiva">
                    <thead>
                        <tr>
                            <th>Trámite</th>
                            <th>Solicitud</th>
                            <th>Tipo</th>
                            <th>UPZ</th>
                            <th>Empresa</th>
                            <th>Fecha límite</th>
                            <th>Estado</th>
                            <th><span class="sr-only">Acciones</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($tramites as $tramite)
                            @php($solicitud = $tramite->solicitud)
                            <tr>
                                <td data-label="Trámite">{{ $tramite->id_tramite }}</td>
                                <td data-label="Solicitud">{{ $solicitud->id_solicitud }}</td>
                                <td data-label="Tipo">{{ $solicitud->residuo?->nombre_tipo_residuo }}</td>
                                <td data-label="UPZ">{{ $solicitud->upz ?? 'Sin UPZ' }}</td>
                                <td data-label="Empresa">{{ $tramite->empresa?->nombre }}</td>
                                <td data-label="Fecha límite">{{ $tramite->fecha_limite?->format('d/m/Y H:i') }}</td>
                                <td data-label="Estado"><span class="etiqueta">{{ str_replace('_', ' ', $tramite->estado_tramite) }}</span></td>
                                <td data-label=""><a href="{{ route('operativo.tramites.show', $tramite->id_tramite) }}">Ver</a></td>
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
