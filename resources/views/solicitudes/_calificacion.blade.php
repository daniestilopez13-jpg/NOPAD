{{--
    Calificación del servicio, dentro del detalle de la solicitud.
    Recibe: $solicitud (con la relación calificacion cargada).

    - Solicitud que no está cerrada: no muestra nada.
    - Cerrada y sin calificar: muestra el formulario.
    - Cerrada y ya calificada: muestra la calificación (no se puede cambiar).
--}}
@php
    $cerrada = $solicitud->estado_solicitud === config('nopad.estado_solicitud.cerrada');
    $calificacion = $cerrada ? $solicitud->calificacion : null;
    $minimo = (int) config('nopad.calificacion_min');
    $maximo = (int) config('nopad.calificacion_max');
    $maxComentario = config('nopad.calificacion_comentario_max');
    $nombres = [1 => 'Muy mala', 2 => 'Mala', 3 => 'Regular', 4 => 'Buena', 5 => 'Excelente'];
@endphp

@if ($cerrada)
    <style>
        .puntuacion { margin: 0 0 14px; padding: 0; border: 0; }
        .puntuacion legend { padding: 0; margin-bottom: 6px; font-weight: bold; }
        .puntuacion .opciones { display: flex; flex-wrap: wrap; gap: 8px 16px; }
        .puntuacion label { display: inline-flex; align-items: center; gap: 6px; cursor: pointer; }
        .estrellas { color: #b26a00; letter-spacing: 2px; font-size: 20px; }
    </style>

    <h2>Calificación del servicio</h2>

    @if ($calificacion)
        <dl class="detalle">
            <dt>Tu puntuación</dt>
            <dd>
                <span class="estrellas" aria-hidden="true">{{ str_repeat('★', (int) $calificacion->puntuacion) }}{{ str_repeat('☆', max(0, $maximo - (int) $calificacion->puntuacion)) }}</span>
                {{ $calificacion->puntuacion }} de {{ $maximo }}
            </dd>
            <dt>Comentario</dt>
            <dd>{{ $calificacion->comentario ?? 'Sin comentario' }}</dd>
            <dt>Fecha</dt>
            <dd>{{ $calificacion->fecha_calificacion->format('d/m/Y') }}</dd>
        </dl>
    @else
        <p>Tu solicitud ya está cerrada. Cuéntanos cómo fue el servicio.</p>

        @error('id_solicitud')
            <p class="alerta error">{{ $message }}</p>
        @enderror

        <form method="POST" action="{{ route('solicitudes.calificacion.store', $solicitud->id_solicitud) }}" novalidate>
            @csrf

            <fieldset class="puntuacion">
                <legend>Puntuación ({{ $minimo }} a {{ $maximo }})</legend>
                <div class="opciones">
                    @foreach (range($minimo, $maximo) as $valor)
                        <label>
                            <input type="radio" name="puntuacion" value="{{ $valor }}" @checked((string) old('puntuacion') === (string) $valor) required>
                            {{ $valor }}@isset($nombres[$valor]) · {{ $nombres[$valor] }}@endisset
                        </label>
                    @endforeach
                </div>
                @error('puntuacion')
                    <p class="alerta error">{{ $message }}</p>
                @enderror
            </fieldset>

            <div class="campo">
                <label for="comentario">Comentario (opcional)</label>
                <textarea id="comentario" name="comentario" maxlength="{{ $maxComentario }}">{{ old('comentario') }}</textarea>
                <p class="ayuda">Máximo {{ $maxComentario }} caracteres.</p>
                @error('comentario')
                    <p class="error">{{ $message }}</p>
                @enderror
            </div>

            <button type="submit" class="boton">Enviar calificación</button>
        </form>
    @endif
@endif
