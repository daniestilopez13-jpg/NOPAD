{{--
    Edición de una solicitud propia (GET /solicitudes/{id}/editar). Solo ciudadano.
    Las fotos no se editan aquí: se agregan desde el detalle. Si la solicitud
    ya no está pendiente, se muestra el aviso en vez del formulario.
    Recibe: $solicitud, $residuos y $upzs.
--}}
@extends('layouts.app')

@section('titulo', "Editar solicitud #{$solicitud->id_solicitud}")

@section('contenido')
    <section class="tarjeta">
        <h1>Editar solicitud #{{ $solicitud->id_solicitud }}</h1>

        @error('estado_solicitud')
            <p class="alerta error">{{ $message }}</p>
        @enderror

        @if ($solicitud->estado_solicitud === config('nopad.estado_solicitud.pendiente'))
            <form method="POST" action="{{ route('solicitudes.update', $solicitud->id_solicitud) }}" novalidate>
                @csrf
                @method('PUT')

                @include('solicitudes._form')

                <div class="acciones">
                    <button type="submit" class="boton">Guardar cambios</button>
                    <a href="{{ route('solicitudes.show', $solicitud->id_solicitud) }}" class="boton secundario">Volver</a>
                </div>
            </form>
        @else
            <p class="alerta error">Solo se puede editar una solicitud pendiente.</p>
            <a href="{{ route('solicitudes.show', $solicitud->id_solicitud) }}" class="boton secundario">Volver</a>
        @endif
    </section>
@endsection
