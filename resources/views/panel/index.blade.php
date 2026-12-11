{{--
    Panel de inicio tras el login (GET /panel). Lo ven todos los roles.
    Saluda a la persona y muestra las tarjetas de su rol; si la cuenta no
    tiene un rol conocido, muestra un aviso en vez de tarjetas.
    Recibe: $ciudadano (la cuenta de la sesión) y $rol (nombre del rol).
--}}
@extends('layouts.app')

@section('titulo', 'Panel')

@section('contenido')
    @php
        $enProceso = config('nopad.estado_solicitud.en_proceso');
        $atendida = config('nopad.estado_solicitud.atendida');

        // Tarjetas por rol: [título, descripción, URL]. Sin URL = el módulo aún no
        // existe; se muestra como "Próximamente" y pasa a enlace cuando se construya.
        $tarjetas = match ($rol) {
            'ciudadano' => [
                ['Mis solicitudes', 'Revisa, edita o cancela tus reportes y agrega fotos.', route('solicitudes.index')],
                ['Nueva solicitud', 'Reporta residuos ordinarios o especiales en Chapinero.', route('solicitudes.create')],
                ['Calificar el servicio', 'Abre una solicitud cerrada para calificarla.', route('solicitudes.index')],
                ['Mis datos', 'Actualiza tu teléfono, tu correo y tu contraseña.', null],
            ],
            'gestor' => [
                ['Solicitudes pendientes', 'Asigna una empresa o cancela la solicitud.', route('gestion.solicitudes.index')],
                ['Solicitudes en proceso', 'Reasigna el trámite a otra empresa.', route('gestion.solicitudes.index', ['estado' => $enProceso])],
                ['Solicitudes atendidas', 'Revisa las fotos de la empresa y cierra la solicitud.', route('gestion.solicitudes.index', ['estado' => $atendida])],
                ['Reporte de solicitudes', 'Consulta por fechas y estado cuántas solicitudes hubo y cómo se atendieron.', route('reportes.solicitudes.index')],
            ],
             'operativo' => [
                ['Trámites asignados y en ejecución', 'Los trámites que debe atender la empresa.', route('operativo.tramites.index')],
                ['Cambiar el estado de un trámite', 'Inicia, finaliza o cancela un trámite.', route('operativo.tramites.index')],
                ['Subir fotos del trámite', 'Adjunta las fotos del trabajo realizado.', route('operativo.tramites.index')],
            ],
            'administrador' => [
                ['Ciudadanos', 'Crea gestores y operativos, activa e inactiva cuentas.', route('admin.ciudadanos.index')],
                ['Empresas recolectoras', 'Registra empresas y actualiza sus datos de contacto.', null],
                ['Consultar roles', 'Revisa los roles del sistema.', null],
                ['Reporte de solicitudes', 'Consulta por fechas y estado cuántas solicitudes hubo y cómo se atendieron.', route('reportes.solicitudes.index')],
            ],
            default => [],
        };
    @endphp

    <section class="tarjeta">
        <h1>Hola, {{ $ciudadano->nombre_ciudadano }}</h1>

        @if ($tarjetas === [])
            <p class="alerta error">Tu cuenta no tiene un rol válido. Comunícate con el administrador.</p>
        @else
            <p>Entraste como <strong>{{ $rol }}</strong>. Elige qué quieres hacer:</p>

            <ul class="tarjetas">
                @foreach ($tarjetas as [$titulo, $descripcion, $url])
                    <li>
                        @if ($url)
                            <a href="{{ $url }}" class="tarjeta-accion">
                                <strong>{{ $titulo }}</strong>
                                <span>{{ $descripcion }}</span>
                            </a>
                        @else
                            <div class="tarjeta-accion proximamente">
                                <strong>{{ $titulo }}</strong>
                                <span>{{ $descripcion }}</span>
                                <br><em>Próximamente</em>
                            </div>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
@endsection
