@extends('layouts.app')

@section('titulo', 'Panel')

@section('contenido')
    <section class="tarjeta">
        <h1>Hola, {{ $ciudadano->nombre_ciudadano }}</h1>
        <p>Entraste como <strong>{{ $rol ?? 'sin rol' }}</strong>. Esto es lo que puedes hacer:</p>

        {{-- Las opciones se convierten en enlaces a medida que se construye cada módulo. --}}
        <ul>
            @switch($rol)
                @case('ciudadano')
                    <li><a href="{{ route('solicitudes.index') }}">Mis solicitudes</a>: crear, editar, cancelar y adjuntar fotos</li>
                    <li>Calificar el servicio de una solicitud atendida</li>
                    <li>Mis datos</li>
                    @break

                @case('gestor')
                    <li>Solicitudes pendientes</li>
                    <li>Asignar o reasignar empresa</li>
                    <li>Cerrar solicitudes</li>
                    @break

                @case('operativo')
                    <li>Trámites asignados y en ejecución</li>
                    <li>Cambiar el estado de un trámite</li>
                    <li>Subir fotos del trámite</li>
                    @break

                @case('administrador')
                    <li>Ciudadanos: crear, editar, activar e inactivar</li>
                    <li>Empresas recolectoras</li>
                    <li>Consultar roles</li>
                    @break

                @default
                    <li>Tu cuenta no tiene un rol válido. Comunícate con el administrador.</li>
            @endswitch
        </ul>
    </section>
@endsection
