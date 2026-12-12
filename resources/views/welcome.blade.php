{{--
    Página de inicio pública (GET /). Explica qué es NOPAD, a quién sirve y cómo
    funciona. Con sesión abierta muestra "Ir a mi panel"; sin sesión, los botones
    de iniciar sesión y de registro.
--}}
@extends('layouts.app')

@section('titulo', 'Inicio')

@section('contenido')
    @php
        $conSesion = auth('ciudadano')->check();

        $roles = [
            ['Ciudadano', 'Reporta residuos ordinarios o especiales, adjunta fotos y sigue el estado de tu solicitud.'],
            ['Gestor', 'Revisa las solicitudes y las asigna a la empresa recolectora que corresponde.'],
            ['Operativo', 'Atiende el trámite asignado y sube las fotos del trabajo realizado.'],
            ['Administrador', 'Gestiona las cuentas de los ciudadanos y las empresas recolectoras.'],
        ];

        $pasos = [
            ['Reportas', 'Indicas la dirección, la UPZ y el tipo de residuo, con fotos si quieres.'],
            ['Se asigna una empresa', 'El gestor envía tu solicitud a la empresa que recolecta ese residuo.'],
            ['Se recoge', 'La empresa atiende el trámite y registra el trabajo con fotos.'],
            ['Calificas el servicio', 'Cuando tu solicitud queda atendida, cuentas cómo te fue.'],
        ];
    @endphp

    <section class="portada">
        <h1>Reporta residuos en Chapinero y sigue su recolección</h1>
        <p>NOPAD conecta a los ciudadanos con las empresas recolectoras: reportas, el gestor asigna una empresa y tú ves el avance hasta que se atiende.</p>

        <div class="acciones">
            @if ($conSesion)
                <a href="{{ route('panel') }}" class="boton claro">Ir a mi panel</a>
            @else
                <a href="{{ route('login') }}" class="boton claro">Iniciar sesión</a>
                <a href="{{ route('registro.create') }}" class="boton secundario">Registrarme</a>
            @endif
        </div>
    </section>

    <section class="seccion">
        <h2>¿A quién sirve?</h2>
        <ul class="tarjetas">
            @foreach ($roles as [$rol, $descripcion])
                <li>
                    <div class="tarjeta-accion">
                        <strong>{{ $rol }}</strong>
                        <span>{{ $descripcion }}</span>
                    </div>
                </li>
            @endforeach
        </ul>
    </section>

    <section class="seccion">
        <h2>Cómo funciona</h2>
        <ol class="pasos">
            @foreach ($pasos as [$paso, $detalle])
                <li>
                    <strong>{{ $paso }}</strong>
                    <span>{{ $detalle }}</span>
                </li>
            @endforeach
        </ol>
    </section>

    <footer class="pie-pagina">
        NOPAD · Proyecto SENA ADSO · Localidad de Chapinero ({{ count(config('nopad.upz_chapinero')) }} UPZ)
    </footer>
@endsection
