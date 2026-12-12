{{--
    Registro público de ciudadanos (GET /registro). Solo para visitantes sin sesión.
    Lo procesa RegistroController@store: la cuenta queda activa y con rol
    ciudadano. No hay campo de rol: nadie puede darse otro rol desde aquí.
--}}
@extends('layouts.app')

@section('titulo', 'Registro')

@section('contenido')
    <section class="tarjeta angosta">
        <h1>Crear cuenta</h1>

        {{-- novalidate: los errores los revisa el servidor y se muestran en español junto a cada campo. --}}
        <form method="POST" action="{{ route('registro.store') }}" novalidate>
            @csrf

            <div class="campo">
                <label for="nombre_ciudadano">Nombre</label>
                <input type="text" id="nombre_ciudadano" name="nombre_ciudadano"
                       value="{{ old('nombre_ciudadano') }}" maxlength="80"
                       autocomplete="given-name" required autofocus>
                @error('nombre_ciudadano')
                    <p class="error">{{ $message }}</p>
                @enderror
            </div>

            <div class="campo">
                <label for="apellido_ciudadano">Apellido</label>
                <input type="text" id="apellido_ciudadano" name="apellido_ciudadano"
                       value="{{ old('apellido_ciudadano') }}" maxlength="80"
                       autocomplete="family-name" required>
                @error('apellido_ciudadano')
                    <p class="error">{{ $message }}</p>
                @enderror
            </div>

            <div class="campo">
                <label for="telefono_ciudadano">Teléfono (opcional)</label>
                <input type="tel" id="telefono_ciudadano" name="telefono_ciudadano"
                       value="{{ old('telefono_ciudadano') }}" maxlength="20"
                       autocomplete="tel">
                @error('telefono_ciudadano')
                    <p class="error">{{ $message }}</p>
                @enderror
            </div>

            <div class="campo">
                <label for="email_ciudadano">Email</label>
                <input type="email" id="email_ciudadano" name="email_ciudadano"
                       value="{{ old('email_ciudadano') }}" maxlength="120"
                       autocomplete="email" required>
                @error('email_ciudadano')
                    <p class="error">{{ $message }}</p>
                @enderror
            </div>

            <div class="campo">
                <label for="contrasena_ciudadano">Contraseña</label>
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

            <button type="submit" class="boton">Registrarme</button>
        </form>

        <p class="pie">¿Ya tienes cuenta? <a href="{{ route('login') }}">Inicia sesión</a></p>
    </section>
@endsection
