{{--
    Campo de fotos compartido por crear solicitud y el detalle.
    Recibe (obligatorias): $disponibles (cuántas fotos más se pueden subir),
    $fotosGuardadas y $bytesGuardados (fotos que la solicitud ya tiene; 0 al crear).
    Opcional: $obligatorias (true en el detalle).

    Los errores pueden venir del Form Request (archivos, archivos.0...), del Service
    (archivo) o de bootstrap/app.php (?fotos=pesadas, cuando la petición superó
    post_max_size y PHP la descartó completa).
--}}
@php
    $maxFotos = config('nopad.evidencias_ciudadano_max_fotos');
    $maxBytes = config('nopad.evidencias_ciudadano_max_bytes_total');
    $mensajePeso = \App\Http\Requests\EvidenciaCiudadanoRequest::mensajeDemasiadoPeso();
    $peticionDescartada = request()->query('fotos') === 'pesadas';

    $mensajesFotos = collect($errors->get('archivos'))
        ->merge(collect($errors->get('archivos.*'))->flatten())
        ->merge($errors->get('archivo'))
        ->when($peticionDescartada, fn ($mensajes) => $mensajes->push($mensajePeso))
        ->unique();
@endphp

<div class="campo">
    <label for="archivos">{{ ($obligatorias ?? false) ? 'Fotos' : 'Fotos (opcionales)' }}</label>
    <input type="file" id="archivos" name="archivos[]" multiple accept=".jpg,.jpeg,.png"
           data-fotos
           data-max-fotos="{{ $maxFotos }}"
           data-max-bytes="{{ $maxBytes }}"
           data-fotos-guardadas="{{ $fotosGuardadas }}"
           data-bytes-guardados="{{ $bytesGuardados }}"
           data-mensaje="{{ $mensajePeso }}">
    <p class="ayuda">
        @if ($fotosGuardadas === 0)
            Puedes subir hasta {{ $disponibles }} {{ $disponibles === 1 ? 'foto' : 'fotos' }}, jpg o png.
        @else
            Puedes subir {{ $disponibles }} {{ $disponibles === 1 ? 'foto' : 'fotos' }} más, jpg o png.
        @endif
        Cada solicitud admite máximo {{ $maxFotos }} fotos y {{ $maxBytes / 1024 / 1024 }} MB en total.
    </p>
    <p class="error" data-aviso-fotos hidden></p>
    @foreach ($mensajesFotos as $mensaje)
        <p class="error">{{ $mensaje }}</p>
    @endforeach
    @if ($peticionDescartada)
        <p class="ayuda">No se guardó nada: vuelve a escribir los datos y a elegir las fotos.</p>
    @elseif ($mensajesFotos->isNotEmpty())
        <p class="ayuda">Por seguridad, el navegador no conserva las fotos elegidas: vuelve a elegirlas.</p>
    @endif
</div>

<script>
    // Revisa en el navegador el número y el peso de las fotos (contando las ya
    // guardadas) y bloquea el envío si se pasan, para que PHP no descarte el formulario.
    (function () {
        document.querySelectorAll('input[data-fotos]:not([data-fotos-listo])').forEach(function (campo) {
            campo.setAttribute('data-fotos-listo', '');
            var aviso = campo.parentElement.querySelector('[data-aviso-fotos]');

            function fotosValidas() {
                var archivos = Array.prototype.slice.call(campo.files || []);
                var total = Number(campo.dataset.fotosGuardadas) + archivos.length;
                var peso = archivos.reduce(function (suma, archivo) { return suma + archivo.size; },
                    Number(campo.dataset.bytesGuardados));
                var valido = total <= Number(campo.dataset.maxFotos) && peso <= Number(campo.dataset.maxBytes);

                aviso.textContent = valido ? '' : campo.dataset.mensaje;
                aviso.hidden = valido;

                return valido;
            }

            campo.addEventListener('change', fotosValidas);
            campo.form.addEventListener('submit', function (evento) {
                if (! fotosValidas()) {
                    evento.preventDefault();
                    campo.focus();
                }
            });
        });
    })();
</script>
