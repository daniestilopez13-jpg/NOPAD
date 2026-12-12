{{--
    Formulario de inicio de sesión (GET /login). Solo para visitantes sin sesión.
    Lo procesa LoginController@store; los errores (credenciales, cuenta inactiva,
    demasiados intentos) llegan en $errors bajo el campo del email.
--}}
@extends('layouts.app')

@section('titulo', 'Iniciar sesión')

@section('contenido')
    <section class="tarjeta angosta">
        <h1>Iniciar sesión</h1>

        {{-- novalidate: los errores los revisa el servidor y se muestran en español junto a cada campo. --}}
        <form method="POST" action="{{ route('login.store') }}" novalidate>
            @csrf

            <div class="campo">
                <label for="email_ciudadano">Email</label>
                <input type="email" id="email_ciudadano" name="email_ciudadano"
                       value="{{ old('email_ciudadano') }}" maxlength="120"
                       autocomplete="email" required autofocus>
                @error('email_ciudadano')
                    <p class="error">{{ $message }}</p>
                @enderror
            </div>

            <div class="campo">
                <label for="contrasena_ciudadano">Contraseña</label>
                <input type="password" id="contrasena_ciudadano" name="contrasena_ciudadano"
                       autocomplete="current-password" required>
                @error('contrasena_ciudadano')
                    <p class="error">{{ $message }}</p>
                @enderror
            </div>

            <button type="submit" class="boton">Entrar</button>
        </form>

        <p class="pie">¿No tienes cuenta? <a href="{{ route('registro.create') }}">Regístrate</a></p>
    </section>
@endsection
