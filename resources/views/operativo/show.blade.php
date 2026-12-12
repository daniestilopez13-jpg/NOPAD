{{--
    Detalle de un trámite para el operativo (GET /operativo/tramites/{id}).

    Muestra la solicitud, el trámite y sus fotos. Mientras el trámite está
    vigente ($vigente) muestra los botones para cambiar el estado y el
    formulario para subir una foto; finalizado o cancelado, solo se consulta.
    Recibe: $tramite (con evidencias), $solicitud y $vigente.
--}}
@extends('layouts.app')

@section('titulo', "Trámite #{$tramite->id_tramite}")

@section('contenido')
    @php
        $estados = config('nopad.estado_tramite');
        $disco = \Illuminate\Support\Facades\Storage::disk(config('nopad.evidencias_disco'));
        // ?fotos=pesadas lo pone bootstrap/app.php cuando PHP descartó la petición por pesar demasiado.
        $peticionDescartada = request()->query('fotos') === 'pesadas';
        $maxMb = config('nopad.evidencia_max_bytes') / 1024 / 1024;

        // Botones de cambio de estado según el estado actual (el Service revisa igual).
        $cambios = match ($tramite->estado_tramite) {
            $estados['asignado'] => [
                [$estados['en_ejecucion'], 'Iniciar trámite', false],
                [$estados['cancelado'], 'Cancelar trámite', true],
            ],
            $estados['en_ejecucion'] => [
                [$estados['finalizado'], 'Finalizar trámite', false],
                [$estados['cancelado'], 'Cancelar trámite', true],
            ],
            default => [],
        };
    @endphp

    <section class="tarjeta">
        <div class="encabezado">
            <h1>Trámite #{{ $tramite->id_tramite }}</h1>
            <span class="etiqueta">{{ str_replace('_', ' ', $tramite->estado_tramite) }}</span>
        </div>

        {{-- Errores de reglas que no son de un campo (vienen de los Services). --}}
        @foreach (['estado_tramite', 'id_tramite'] as $campo)
            @error($campo)
                <p class="alerta error">{{ $message }}</p>
            @enderror
        @endforeach

        <dl class="detalle">
            <dt>Solicitud</dt>
            <dd>#{{ $solicitud?->id_solicitud }}</dd>
            <dt>Tipo de residuo</dt>
            <dd>{{ $solicitud?->residuo?->nombre_tipo_residuo }}</dd>
            <dt>Dirección</dt>
            <dd>{{ $solicitud?->direccion }}</dd>
            <dt>UPZ</dt>
            <dd>{{ $solicitud?->upz ?? 'Sin UPZ' }}</dd>
            <dt>Descripción</dt>
            <dd>{{ $solicitud?->descripcion ?? 'Sin descripción' }}</dd>
            <dt>Empresa</dt>
            <dd>{{ $tramite->empresa?->nombre }}</dd>
            <dt>Creado</dt>
            <dd>{{ $tramite->fecha_creacion?->format('d/m/Y H:i') }}</dd>
            <dt>Fecha límite</dt>
            <dd>{{ $tramite->fecha_limite?->format('d/m/Y H:i') }}</dd>
            <dt>Observaciones</dt>
            <dd>{{ $tramite->observaciones ?? '—' }}</dd>
        </dl>

        {{-- Cambiar el estado del trámite. --}}
        @if ($cambios)
            <h2>Cambiar el estado</h2>

            <div class="acciones">
                @foreach ($cambios as [$nuevoEstado, $texto, $peligro])
                    <form method="POST" action="{{ route('operativo.tramites.estado', $tramite->id_tramite) }}"
                          @if ($peligro) onsubmit="return confirm('¿Seguro que quieres cancelar este trámite? La solicitud vuelve a quedar pendiente.');" @endif>
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="estado_tramite" value="{{ $nuevoEstado }}">
                        <button type="submit" class="boton {{ $peligro ? 'peligro' : '' }}">{{ $texto }}</button>
                    </form>
                @endforeach
            </div>
        @endif

        <h2>Fotos del trámite ({{ $tramite->evidencias->count() }})</h2>

        @if ($tramite->evidencias->isEmpty())
            <p>Aún no hay fotos de este trámite.</p>
        @else
            <ul class="fotos">
                @foreach ($tramite->evidencias as $foto)
                    <li>
                        <a href="{{ $disco->url($foto->ruta_archivo) }}" target="_blank" rel="noopener">
                            <img src="{{ $disco->url($foto->ruta_archivo) }}"
                                 alt="{{ $foto->descripcion ?? 'Foto del '.$foto->fecha_evidencia?->format('d/m/Y') }}">
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif

        {{-- Subir una foto: solo mientras el trámite sigue vigente. --}}
        @if ($vigente)
            <h2>Subir una foto</h2>

            @if ($peticionDescartada)
                <p class="alerta error">La foto pesa demasiado. Máximo {{ $maxMb }} MB.</p>
            @endif

            <form method="POST" action="{{ route('operativo.tramites.evidencias.store', $tramite->id_tramite) }}"
                  enctype="multipart/form-data" novalidate>
                @csrf

                <div class="campo">
                    <label for="archivo">Foto</label>
                    <input type="file" id="archivo" name="archivo" accept=".jpg,.jpeg,.png" required>
                    <p class="ayuda">Foto jpg o png, de máximo {{ $maxMb }} MB.</p>
                    @error('archivo')
                        <p class="error">{{ $message }}</p>
                    @enderror
                </div>

                <div class="campo">
                    <label for="descripcion">Descripción (opcional)</label>
                    <textarea id="descripcion" name="descripcion" maxlength="{{ config('nopad.evidencia_descripcion_max') }}">{{ old('descripcion') }}</textarea>
                    <p class="ayuda">Máximo {{ config('nopad.evidencia_descripcion_max') }} caracteres.</p>
                    @error('descripcion')
                        <p class="error">{{ $message }}</p>
                    @enderror
                </div>

                <div class="campo">
                    <label for="fecha_evidencia">Fecha de la foto</label>
                    <input type="date" id="fecha_evidencia" name="fecha_evidencia"
                           value="{{ old('fecha_evidencia') }}" max="{{ now()->toDateString() }}" required>
                    <p class="ayuda">Día en que se tomó la foto.</p>
                    @error('fecha_evidencia')
                        <p class="error">{{ $message }}</p>
                    @enderror
                </div>

                <button type="submit" class="boton">Subir foto</button>
            </form>
        @endif

        <div class="acciones">
            <a href="{{ route('operativo.tramites.index') }}" class="boton secundario">Volver a los trámites</a>
        </div>
    </section>
@endsection
