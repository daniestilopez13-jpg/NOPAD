{{--
    Detalle de una solicitud para el gestor (GET /gestion/solicitudes/{id}).

    Muestra los datos de la solicitud (con email y teléfono del ciudadano, que
    el gestor necesita para contactarlo), las fotos del ciudadano, los trámites
    y las fotos de la empresa del último trámite. Las acciones dependen del estado:
      - pendiente:       asignar a una empresa o cancelar.
      - trámite vigente: reasignar a otra empresa.
      - atendida:        cerrar.
    Recibe: $solicitud, $tramiteVigente, $ultimoTramite, $fotosEmpresa y
    $empresas (las que recolectan el tipo de residuo de la solicitud).
--}}
@extends('layouts.app')

@section('titulo', "Solicitud #{$solicitud->id_solicitud}")

@section('contenido')
    @php
        $estados = config('nopad.estado_solicitud');
        $pendiente = $solicitud->estado_solicitud === $estados['pendiente'];
        $atendida = $solicitud->estado_solicitud === $estados['atendida'];
        $plazoHoras = config('nopad.tramite_plazo_horas');
        $disco = \Illuminate\Support\Facades\Storage::disk(config('nopad.evidencias_disco'));
    @endphp

    <section class="tarjeta">
        <div class="encabezado">
            <h1>Solicitud #{{ $solicitud->id_solicitud }}</h1>
            <span class="etiqueta {{ $solicitud->estado_solicitud }}">{{ str_replace('_', ' ', $solicitud->estado_solicitud) }}</span>
        </div>

        {{-- Errores de reglas que no son de un campo (vienen de los Services). --}}
        @foreach (['id_solicitud', 'estado_solicitud', 'estado_tramite'] as $campo)
            @error($campo)
                <p class="alerta error">{{ $message }}</p>
            @enderror
        @endforeach

        <dl class="detalle">
            <dt>Ciudadano</dt>
            <dd>
                {{ $solicitud->ciudadano?->nombre_ciudadano }} {{ $solicitud->ciudadano?->apellido_ciudadano }}
                · {{ $solicitud->ciudadano?->email_ciudadano }}
                @if ($solicitud->ciudadano?->telefono_ciudadano)
                    · {{ $solicitud->ciudadano->telefono_ciudadano }}
                @endif
            </dd>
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
            @if ($solicitud->fecha_cierre)
                <dt>Fecha de cierre</dt>
                <dd>{{ $solicitud->fecha_cierre->format('d/m/Y') }}</dd>
            @endif
        </dl>

        <h2>Fotos del ciudadano ({{ $solicitud->evidencias->count() }})</h2>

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

        <h2>Trámites</h2>

        @if ($solicitud->tramites->isEmpty())
            <p>Aún no se asigna una empresa.</p>
        @else
            <div class="tabla-contenedor">
                <table>
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Empresa</th>
                            <th>Creado</th>
                            <th>Fecha límite</th>
                            <th>Estado</th>
                            <th>Observaciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($solicitud->tramites->sortByDesc('fecha_creacion') as $tramite)
                            <tr>
                                <td>{{ $tramite->id_tramite }}</td>
                                <td>{{ $tramite->empresa?->nombre }}</td>
                                <td>{{ $tramite->fecha_creacion?->format('d/m/Y H:i') }}</td>
                                <td>{{ $tramite->fecha_limite?->format('d/m/Y H:i') }}</td>
                                <td>{{ str_replace('_', ' ', $tramite->estado_tramite) }}</td>
                                <td>{{ $tramite->observaciones ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @if ($ultimoTramite)
            <h2>Fotos de la empresa (trámite #{{ $ultimoTramite->id_tramite }})</h2>

            @if ($fotosEmpresa->isEmpty())
                <p>La empresa aún no ha subido fotos.</p>
            @else
                <ul class="fotos">
                    @foreach ($fotosEmpresa as $foto)
                        <li>
                            <a href="{{ $disco->url($foto->ruta_archivo) }}" target="_blank" rel="noopener">
                                <img src="{{ $disco->url($foto->ruta_archivo) }}"
                                     alt="{{ $foto->descripcion ?? 'Foto de la empresa del '.$foto->fecha_evidencia?->format('d/m/Y') }}">
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        @endif

        {{-- Pendiente: asignar a una empresa o cancelar. --}}
        @if ($pendiente)
            <h2>Asignar a una empresa</h2>

            <form method="POST" action="{{ route('gestion.tramites.store', $solicitud->id_solicitud) }}" novalidate>
                @csrf

                <div class="campo">
                    <label for="id_empresas">Empresa</label>
                    <select id="id_empresas" name="id_empresas">
                        <option value="">Empresa por defecto del tipo de residuo</option>
                        @foreach ($empresas as $empresa)
                            <option value="{{ $empresa->id_empresas }}"
                                @selected((string) old('id_empresas') === (string) $empresa->id_empresas)>
                                {{ $empresa->nombre }}
                            </option>
                        @endforeach
                    </select>
                    <p class="ayuda">Solo aparecen las empresas que recolectan este tipo de residuo.</p>
                    @error('id_empresas')
                        <p class="error">{{ $message }}</p>
                    @enderror
                </div>

                <div class="campo">
                    <label for="fecha_limite">Fecha límite (opcional)</label>
                    <input type="datetime-local" id="fecha_limite" name="fecha_limite" value="{{ old('fecha_limite') }}">
                    <p class="ayuda">Si la dejas vacía, el plazo es de {{ $plazoHoras }} horas. No puede pasar de {{ $plazoHoras }} horas.</p>
                    @error('fecha_limite')
                        <p class="error">{{ $message }}</p>
                    @enderror
                </div>

                <div class="campo">
                    <label for="observaciones">Observaciones (opcionales)</label>
                    <textarea id="observaciones" name="observaciones" maxlength="500">{{ old('observaciones') }}</textarea>
                    @error('observaciones')
                        <p class="error">{{ $message }}</p>
                    @enderror
                </div>

                <button type="submit" class="boton">Asignar</button>
            </form>

            <div class="acciones">
                <form method="POST" action="{{ route('gestion.solicitudes.destroy', $solicitud->id_solicitud) }}"
                      onsubmit="return confirm('¿Seguro que quieres cancelar esta solicitud? No se puede deshacer.');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="boton peligro">Cancelar solicitud</button>
                </form>
            </div>
        @endif

        {{-- Trámite vigente: pasarlo a otra empresa. --}}
        @if ($tramiteVigente)
            <h2>Reasignar el trámite #{{ $tramiteVigente->id_tramite }}</h2>

            <form method="POST" action="{{ route('gestion.tramites.update', $tramiteVigente->id_tramite) }}" novalidate>
                @csrf
                @method('PUT')

                <div class="campo">
                    <label for="id_empresas">Empresa nueva</label>
                    <select id="id_empresas" name="id_empresas" required>
                        <option value="">Seleccione una empresa</option>
                        @foreach ($empresas as $empresa)
                            {{-- La empresa actual no se ofrece: el Service exige que la nueva sea distinta. --}}
                            @continue((int) $empresa->id_empresas === (int) $tramiteVigente->id_empresas)
                            <option value="{{ $empresa->id_empresas }}"
                                @selected((string) old('id_empresas') === (string) $empresa->id_empresas)>
                                {{ $empresa->nombre }}
                            </option>
                        @endforeach
                    </select>
                    <p class="ayuda">Empresa actual: {{ $tramiteVigente->empresa?->nombre }}. El trámite vuelve a "asignado" y conserva su fecha límite.</p>
                    @error('id_empresas')
                        <p class="error">{{ $message }}</p>
                    @enderror
                </div>

                <div class="campo">
                    <label for="observaciones">Observaciones (opcionales)</label>
                    <textarea id="observaciones" name="observaciones" maxlength="500">{{ old('observaciones') }}</textarea>
                    @error('observaciones')
                        <p class="error">{{ $message }}</p>
                    @enderror
                </div>

                <button type="submit" class="boton">Reasignar</button>
            </form>
        @endif

        {{-- Atendida: el gestor la cierra (el Service exige el trámite finalizado). --}}
        @if ($atendida)
            <div class="acciones">
                <form method="POST" action="{{ route('gestion.solicitudes.cerrar', $solicitud->id_solicitud) }}">
                    @csrf
                    @method('PATCH')
                    <button type="submit" class="boton">Cerrar solicitud</button>
                </form>
            </div>
        @endif

        <div class="acciones">
            <a href="{{ route('gestion.solicitudes.index', ['estado' => $solicitud->estado_solicitud]) }}"
               class="boton secundario">Volver a la bandeja</a>
        </div>
    </section>
@endsection
