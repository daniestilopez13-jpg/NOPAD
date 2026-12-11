{{-- Listado de cuentas del administrador: todas las cuentas con su rol y estado, filtro por estado, activar (PATCH) e inactivar (DELETE). La cuenta propia no se puede inactivar. --}}
@extends('layouts.app')

@section('titulo', 'Cuentas')

@section('contenido')
    @php
        // Pestañas del filtro: valor en la URL => texto.
        $pestanas = [null => 'Todas', 'activas' => 'Activas', 'inactivas' => 'Inactivas'];
    @endphp

    <section class="tarjeta">
        <h1>Cuentas</h1>

        @error('estado')
            <p class="alerta error">{{ $message }}</p>
        @enderror
        @error('cuenta')
            <p class="alerta error">{{ $message }}</p>
        @enderror

        <nav aria-label="Filtrar por estado">
            <ul class="pestanas">
                @foreach ($pestanas as $valor => $texto)
                    <li>
                        <a href="{{ route('admin.ciudadanos.index', $valor ? ['estado' => $valor] : []) }}" class="pestana"@if (($valor ?: null) === $filtro) aria-current="page"@endif>{{ $texto }}</a>
                    </li>
                @endforeach
            </ul>
        </nav>

        <div class="acciones">
            <a href="{{ route('admin.ciudadanos.create') }}" class="boton">Crear gestor u operativo</a>
        </div>

        @if ($cuentas->total() === 0)
            <p>No hay cuentas para mostrar.</p>
        @else
            <p class="resumen">{{ $cuentas->total() }} {{ $cuentas->total() === 1 ? 'cuenta' : 'cuentas' }}.</p>

            <div class="tabla-contenedor">
                <table class="tabla-responsiva">
                    <thead>
                        <tr>
                            <th>Nombre</th>
                            <th>Email</th>
                            <th>Rol</th>
                            <th>Estado</th>
                            <th><span class="sr-only">Acciones</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($cuentas as $cuenta)
                            @php
                                $activa = (int) $cuenta->estado_ciudadano === config('nopad.estado_activo');
                            @endphp
                            <tr>
                                <td data-label="Nombre">{{ $cuenta->nombre_ciudadano }} {{ $cuenta->apellido_ciudadano }}</td>
                                <td data-label="Email">{{ $cuenta->email_ciudadano }}</td>
                                <td data-label="Rol">{{ $cuenta->rol?->nombre_rol ?? 'Sin rol' }}</td>
                                <td data-label="Estado"><span class="etiqueta {{ $activa ? '' : 'cancelada' }}">{{ $activa ? 'Activa' : 'Inactiva' }}</span></td>
                                <td data-label="">
                                    @if ((int) $cuenta->id_ciudadano === $idAdministrador)
                                        Tu cuenta
                                    @elseif ($activa)
                                        <form method="POST" action="{{ route('admin.ciudadanos.destroy', $cuenta->id_ciudadano) }}"
                                              onsubmit="return confirm('¿Seguro que quieres inactivar esta cuenta? No podrá iniciar sesión.');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="boton peligro pequeno">Inactivar</button>
                                        </form>
                                    @else
                                        <form method="POST" action="{{ route('admin.ciudadanos.activar', $cuenta->id_ciudadano) }}">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" class="boton pequeno">Activar</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($cuentas->hasPages())
                <nav class="acciones" aria-label="Páginas del listado">
                    @if ($cuentas->previousPageUrl())
                        <a href="{{ $cuentas->previousPageUrl() }}" class="boton secundario pequeno">Anterior</a>
                    @endif
                    <span>Página {{ $cuentas->currentPage() }} de {{ $cuentas->lastPage() }}</span>
                    @if ($cuentas->nextPageUrl())
                        <a href="{{ $cuentas->nextPageUrl() }}" class="boton secundario pequeno">Siguiente</a>
                    @endif
                </nav>
            @endif
        @endif

        <div class="acciones">
            <a href="{{ route('panel') }}" class="boton secundario">Volver al panel</a>
        </div>
    </section>
@endsection
