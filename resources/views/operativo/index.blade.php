@extends('layouts.app')

@section('titulo', 'Trámites en curso')

@section('contenido')
    <section class="tarjeta">
        <h1>Trámites en curso</h1>

        <p>Trámites asignados o en ejecución. Los más antiguos van primero.</p>

        @if ($filas->isEmpty())
            <p>No hay trámites en curso.</p>
        @else
            <div class="tabla-contenedor">
                <table>
                    <thead>
                        <tr>
                            <th>Trámite</th>
                            <th>Solicitud</th>
                            <th>Tipo</th>
                            <th>UPZ</th>
                            <th>Empresa</th>
                            <th>Fecha límite</th>
                            <th>Estado</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($filas as $fila)
                            @php
                                $solicitud = $fila['solicitud'];
                                $tramite = $fila['tramite'];
                            @endphp
                            <tr>
                                <td>{{ $tramite->id_tramite }}</td>
                                <td>{{ $solicitud->id_solicitud }}</td>
                                <td>{{ $solicitud->residuo?->nombre_tipo_residuo }}</td>
                                <td>{{ $solicitud->upz ?? 'Sin UPZ' }}</td>
                                <td>{{ $tramite->empresa?->nombre }}</td>
                                <td>{{ $tramite->fecha_limite?->format('d/m/Y H:i') }}</td>
                                <td><span class="etiqueta">{{ str_replace('_', ' ', $tramite->estado_tramite) }}</span></td>
                                <td><a href="{{ route('operativo.tramites.show', $tramite->id_tramite) }}">Ver</a></td>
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
