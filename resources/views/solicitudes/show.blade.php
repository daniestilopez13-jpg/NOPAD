{{--
    Detalle de una solicitud propia (GET /solicitudes/{id}). Solo ciudadano.
    Datos, trámite más reciente, fotos, formulario para subir más mientras
    queden cupos y la calificación del servicio (solicitudes._calificacion).
    Recibe: $solicitud, $maxFotos y $bytesGuardados (para avisar en el
    navegador antes de pasar el peso máximo).
--}}
@extends('layouts.app')

@section('titulo', "Solicitud #{$solicitud->id_solicitud}")

@section('contenido')
    @php
        $pendiente = $solicitud->estado_solicitud === config('nopad.estado_solicitud.pendiente');
        $disponibles = max(0, $maxFotos - $solicitud->evidencias->count());
        // Si hubo reasignaciones, se muestra el trámite más reciente.
        $tramite = $solicitud->tramites->sortByDesc('fecha_creacion')->first();
        $disco = \Illuminate\Support\Facades\Storage::disk(config('nopad.evidencias_disco'));
    @endphp

    <section class="tarjeta">
        <div class="encabezado">
            <h1>Solicitud #{{ $solicitud->id_solicitud }}</h1>
            <span class="etiqueta {{ $solicitud->estado_solicitud }}">{{ str_replace('_', ' ', $solicitud->estado_solicitud) }}</span>
        </div>

        @error('estado_solicitud')
            <p class="alerta error">{{ $message }}</p>
        @enderror

        <dl class="detalle">
            <dt>Fecha del reporte</dt>
            <dd>{{ $solicitud->fecha_reporte->format('d/m/Y') }} a las {{ substr($solicitud->hora_reporte, 0, 5) }}</dd>
            <dt>Tipo de residuo</dt>
            <dd>{{ $solicitud->residuo?->nombre_tipo_residuo }}</dd>
            <dt>Dirección</dt>
            <dd>{{ $solicitud->direccion }}</dd>
            <dt>UPZ</dt>
            <dd>{{ $solicitud->upz ?? 'Sin UPZ' }}</dd>
            <dt>Descripción</dt>
            <dd>{{ $solicitud->descripcion ?? 'Sin descripción' }}</dd>
            <dt>Prioridad</dt>
            <dd><span class="etiqueta {{ $solicitud->prioridad }}">{{ $solicitud->prioridad }}</span></dd>
            <dt>Trámite</dt>
            <dd>
                @if ($tramite)
                    {{ $tramite->empresa?->nombre }} · {{ str_replace('_', ' ', $tramite->estado_tramite) }}
                @else
                    Aún no se asigna una empresa.
                @endif
            </dd>
            @if ($solicitud->fecha_cierre)
                <dt>Fecha de cierre</dt>
                <dd>{{ $solicitud->fecha_cierre->format('d/m/Y') }}</dd>
            @endif
        </dl>

        @if ($pendiente)
            <div class="acciones">
                <a href="{{ route('solicitudes.edit', $solicitud->id_solicitud) }}" class="boton">Editar</a>
                <form method="POST" action="{{ route('solicitudes.destroy', $solicitud->id_solicitud) }}"
                      onsubmit="return confirm('¿Seguro que quieres cancelar esta solicitud? No se puede deshacer.');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="boton peligro">Cancelar solicitud</button>
                </form>
            </div>
        @endif

        <h2>Fotos ({{ $solicitud->evidencias->count() }} de {{ $maxFotos }})</h2>

        @if ($solicitud->evidencias->isEmpty())
            <p>Esta solicitud no tiene fotos.</p>
        @else
            <ul class="fotos">
                @foreach ($solicitud->evidencias as $evidencia)
                    <li>
                        <a href="{{ $disco->url($evidencia->ruta_archivo) }}" target="_blank" rel="noopener">
                            <img src="{{ $disco->url($evidencia->ruta_archivo) }}"
                                 alt="Foto del {{ \Illuminate\Support\Carbon::parse($evidencia->fecha_evidencia)->format('d/m/Y') }}">
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif

        @if ($disponibles > 0)
            <form method="POST" action="{{ route('solicitudes.evidencias.store', $solicitud->id_solicitud) }}"
                  enctype="multipart/form-data" novalidate>
                @csrf

                @include('solicitudes._fotos', [
                    'obligatorias' => true,
                    'fotosGuardadas' => $solicitud->evidencias->count(),
                    'bytesGuardados' => $bytesGuardados,
                ])

                @error('fecha_evidencia')
                    <p class="alerta error">{{ $message }}</p>
                @enderror

                <button type="submit" class="boton">Subir fotos</button>
            </form>
        @endif

        @include('solicitudes._calificacion')

        <div class="acciones">
            <a href="{{ route('solicitudes.index') }}" class="boton secundario">Volver a mis solicitudes</a>
        </div>
    </section>
@endsection
