{{-- Formulario del administrador para crear una cuenta de gestor u operativo. Solo ofrece esos dos roles; CiudadanoService vuelve a revisarlo. --}}
@extends('layouts.app')

@section('titulo', 'Crear gestor u operativo')

@section('contenido')
    <section class="tarjeta angosta">
        <h1>Crear gestor u operativo</h1>

        <form method="POST" action="{{ route('admin.ciudadanos.store') }}" novalidate>
            @csrf

            <div class="campo">
                <label for="id_rol">Rol</label>
                <select id="id_rol" name="id_rol" required autofocus>
                    <option value="">Elige un rol</option>
                    @foreach ($roles as $idRol => $nombreRol)
                        <option value="{{ $idRol }}" @selected((string) old('id_rol') === (string) $idRol)>{{ $nombreRol }}</option>
                    @endforeach
                </select>
                @error('id_rol')
                    <p class="error">{{ $message }}</p>
                @enderror
            </div>

            <div class="campo">
                <label for="nombre_ciudadano">Nombre</label>
                <input type="text" id="nombre_ciudadano" name="nombre_ciudadano"
                       value="{{ old('nombre_ciudadano') }}" maxlength="80" required>
                @error('nombre_ciudadano')
                    <p class="error">{{ $message }}</p>
                @enderror
            </div>

            <div class="campo">
                <label for="apellido_ciudadano">Apellido</label>
                <input type="text" id="apellido_ciudadano" name="apellido_ciudadano"
                       value="{{ old('apellido_ciudadano') }}" maxlength="80" required>
                @error('apellido_ciudadano')
                    <p class="error">{{ $message }}</p>
                @enderror
            </div>

            <div class="campo">
                <label for="telefono_ciudadano">Teléfono (opcional)</label>
                <input type="tel" id="telefono_ciudadano" name="telefono_ciudadano"
                       value="{{ old('telefono_ciudadano') }}" maxlength="20">
                @error('telefono_ciudadano')
                    <p class="error">{{ $message }}</p>
                @enderror
            </div>

            <div class="campo">
                <label for="email_ciudadano">Email</label>
                <input type="email" id="email_ciudadano" name="email_ciudadano"
                       value="{{ old('email_ciudadano') }}" maxlength="120" required>
                @error('email_ciudadano')
                    <p class="error">{{ $message }}</p>
                @enderror
            </div>

            <div class="campo">
                <label for="contrasena_ciudadano">Contraseña inicial</label>
                <input type="password" id="contrasena_ciudadano" name="contrasena_ciudadano"
                       minlength="8" maxlength="72" autocomplete="new-password" required>
                <p class="ayuda">Mínimo 8 caracteres.</p>
                @error('contrasena_ciudadano')
                    <p class="error">{{ $message }}</p>
                @enderror
            </div>

            <div class="campo">
                <label for="contrasena_ciudadano_confirmation">Repite la contraseña</label>
                <input type="password" id="contrasena_ciudadano_confirmation"
                       name="contrasena_ciudadano_confirmation"
                       maxlength="72" autocomplete="new-password" required>
            </div>

            <button type="submit" class="boton">Crear cuenta</button>
        </form>

        <p class="pie"><a href="{{ route('admin.ciudadanos.index') }}">Volver a las cuentas</a></p>
    </section>
@endsection
