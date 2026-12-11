{{--
    Formulario de solicitud nueva (GET /solicitudes/crear). Solo ciudadano.
    La solicitud y sus fotos se envían juntas en un solo formulario.
    Recibe: $residuos y $upzs (los usa solicitudes._form).
--}}
@extends('layouts.app')

@section('titulo', 'Nueva solicitud')

@section('contenido')
    <section class="tarjeta">
        <h1>Nueva solicitud</h1>

        @error('id_ciudadano')
            <p class="alerta error">{{ $message }}</p>
        @enderror

        <form method="POST" action="{{ route('solicitudes.store') }}" enctype="multipart/form-data" novalidate>
            @csrf

            @include('solicitudes._form')

            @include('solicitudes._fotos', [
                'disponibles' => config('nopad.evidencias_ciudadano_max_fotos'),
                'fotosGuardadas' => 0,
                'bytesGuardados' => 0,
            ])

            <div class="acciones">
                <button type="submit" class="boton">Registrar solicitud</button>
                <a href="{{ route('solicitudes.index') }}" class="boton secundario">Volver</a>
            </div>
        </form>
    </section>
@endsection
