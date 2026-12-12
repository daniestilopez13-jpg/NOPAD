{{--
    Plantilla base de todas las pantallas (menos el PDF del reporte).

    Trae los estilos de toda la aplicación, la barra superior con la sesión y el
    aviso verde de éxito (session('success')) o el neutro (session('aviso')).
    Cada vista la usa con @extends('layouts.app') y llena dos secciones:
      - titulo:    texto de la pestaña del navegador.
      - contenido: el cuerpo de la pantalla.
--}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('titulo', 'Inicio') | NOPAD</title>
    <style>
        /* Colores de NOPAD. El verde oscuro viene del logo; el verde es el de botones y enlaces. */
        :root {
            --verde: #2e7d32;
            --verde-hover: #256528;
            --verde-oscuro: #0f2a1c;
            --suave: #e3f2e4;
            --fondo: #eef6ee;
            --texto: #1f2d1f;
            --texto-suave: #5b6b5b;
            --borde: #dfe8df;
            --borde-campo: #a9b9a9;
            --encabezado-tabla: #f3f8f3;
            --peligro: #c62828;
            --peligro-hover: #a11f1f;
            --peligro-suave: #fdecea;
            --estrella: #b26a00;
            --blanco: #ffffff;
            --radio: 8px;
        }

        * { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: Arial, Helvetica, sans-serif;
            background: var(--fondo);
            color: var(--texto);
            line-height: 1.4;
        }
        a { color: var(--verde); }
        a:focus-visible, button:focus-visible, .boton:focus-visible {
            outline: 3px solid #f9a825;
            outline-offset: 2px;
        }

        /* Barra superior */
        .barra {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 8px 16px;
            padding: 12px 16px;
            background: var(--verde-oscuro);
            color: var(--blanco);
        }
        .barra a { color: var(--blanco); text-decoration: none; }
        .marca { font-size: 22px; font-weight: bold; letter-spacing: 1px; }
        .sesion { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 12px; }
        .sesion form { margin: 0; }
        .sesion .rol { color: #b9d8bd; font-size: 14px; }
        .sesion a:not(.boton):hover { text-decoration: underline; }

        /* Contenido y tarjetas */
        .contenido { max-width: 960px; margin: 24px auto; padding: 0 16px; }
        .tarjeta {
            padding: 24px;
            background: var(--blanco);
            border-radius: var(--radio);
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
        }
        .tarjeta.angosta { max-width: 440px; margin: 0 auto; }
        h1 { margin: 0 0 16px; font-size: 24px; }
        h2 { margin: 24px 0 12px; font-size: 19px; }
        .resumen { margin: 0 0 12px; color: var(--texto-suave); }
        /* Texto solo para lectores de pantalla. */
        .sr-only { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; }

        /* Avisos */
        .alerta { margin: 0 0 16px; padding: 12px 16px; border-radius: 4px; }
        .alerta.exito { background: var(--suave); border-left: 4px solid var(--verde); }
        .alerta.aviso { background: #fff; border-left: 4px solid var(--texto-suave); }
        .alerta.error { background: var(--peligro-suave); border-left: 4px solid var(--peligro); }
        .alerta ul { margin: 0; padding-left: 18px; }

        /* Formularios */
        .campo { margin-bottom: 14px; }
        .campo label { display: block; margin-bottom: 4px; font-weight: bold; }
        .campo input, .campo select, .campo textarea {
            width: 100%;
            padding: 10px;
            font-size: 16px;
            font-family: inherit;
            background: var(--blanco);
            border: 1px solid var(--borde-campo);
            border-radius: 4px;
        }
        .campo textarea { min-height: 90px; resize: vertical; }
        .campo input:focus, .campo select:focus, .campo textarea:focus { outline: 2px solid var(--verde); border-color: var(--verde); }
        .campo .ayuda { margin: 4px 0 0; font-size: 13px; color: var(--texto-suave); }
        .campo .error { margin: 4px 0 0; font-size: 14px; color: var(--peligro); }

        /* Botones */
        .boton {
            display: inline-block;
            padding: 10px 24px;
            font-size: 16px;
            font-family: inherit;
            background: var(--verde);
            color: var(--blanco);
            border: 1px solid var(--verde);
            border-radius: 4px;
            text-decoration: none;
            cursor: pointer;
        }
        .boton:hover { background: var(--verde-hover); border-color: var(--verde-hover); }
        .boton.claro { background: var(--blanco); color: var(--verde); border-color: var(--blanco); }
        .boton.claro:hover { background: var(--suave); }
        .boton.peligro { background: var(--peligro); border-color: var(--peligro); }
        .boton.peligro:hover { background: var(--peligro-hover); }
        .boton.secundario { background: var(--blanco); color: var(--verde); border-color: var(--verde); }
        .boton.secundario:hover { background: var(--suave); }
        .boton.pequeno { padding: 6px 14px; font-size: 14px; }

        .pie { margin: 16px 0 0; text-align: center; }
        .encabezado { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 16px; }
        .encabezado h1 { margin: 0; }
        .acciones { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 16px; }
        .acciones form { margin: 0; }

        /* Pestañas (filtros por estado). La activa lleva aria-current="page". */
        .pestanas { display: flex; flex-wrap: wrap; gap: 4px; margin: 0 0 16px; padding: 0; border-bottom: 2px solid var(--borde); list-style: none; }
        .pestana {
            display: block;
            padding: 8px 14px;
            color: var(--texto-suave);
            text-decoration: none;
            border-bottom: 3px solid transparent;
            margin-bottom: -2px;
        }
        .pestana:hover { color: var(--verde); background: var(--encabezado-tabla); }
        .pestana[aria-current="page"] { color: var(--verde); font-weight: bold; border-bottom-color: var(--verde); }

        /* Tarjetas de acción (panel). Las que aún no existen van sin enlace. */
        .tarjetas { display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 12px; margin: 0; padding: 0; list-style: none; }
        .tarjeta-accion {
            display: block;
            height: 100%;
            padding: 16px;
            background: var(--blanco);
            color: var(--texto);
            border: 1px solid var(--borde);
            border-left: 4px solid var(--verde);
            border-radius: var(--radio);
            text-decoration: none;
        }
        a.tarjeta-accion:hover { border-color: var(--verde); background: var(--encabezado-tabla); }
        .tarjeta-accion strong { display: block; margin-bottom: 4px; color: var(--verde); font-size: 17px; }
        .tarjeta-accion span { color: var(--texto-suave); font-size: 14px; }
        .tarjeta-accion.proximamente { border-left-color: var(--borde-campo); background: #f7f9f7; }
        .tarjeta-accion.proximamente strong { color: var(--texto-suave); }
        .tarjeta-accion em { display: inline-block; margin-top: 8px; padding: 2px 8px; font-size: 12px; font-style: normal; background: #eeeeee; border-radius: 12px; }

        /* Tablas */
        .tabla-contenedor { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 10px 8px; text-align: left; border-bottom: 1px solid var(--borde); }
        th { background: var(--encabezado-tabla); }
        td a { color: var(--verde); }

        /* Etiquetas de estado y prioridad */
        .etiqueta { display: inline-block; padding: 2px 8px; font-size: 13px; border-radius: 12px; background: var(--suave); white-space: nowrap; }
        .etiqueta.pendiente { background: #fff4d6; color: #7a5600; }
        .etiqueta.en_proceso { background: #dcecfb; color: #134a7c; }
        .etiqueta.cerrada, .etiqueta.cancelada { background: #eeeeee; color: #555555; }
        .etiqueta.alta { background: var(--peligro-suave); color: var(--peligro-hover); }

        /* Página de inicio (welcome) */
        .portada {
            padding: 40px 24px;
            background: var(--verde-oscuro);
            color: var(--blanco);
            border-radius: var(--radio);
        }
        .portada h1 { margin: 0 0 12px; font-size: 30px; line-height: 1.2; }
        .portada p { max-width: 640px; margin: 0 0 20px; font-size: 18px; color: #d6e8d8; }
        .portada .acciones { margin-top: 0; }
        .portada .boton.secundario { background: transparent; color: var(--blanco); border-color: var(--blanco); }
        .portada .boton.secundario:hover { background: rgba(255, 255, 255, 0.12); }
        .seccion { margin-top: 24px; }
        .seccion h2 { margin-top: 0; }
        .pasos { display: grid; grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); gap: 12px; margin: 0; padding: 0; list-style: none; counter-reset: paso; }
        .pasos li { position: relative; padding: 16px 16px 16px 56px; background: var(--blanco); border: 1px solid var(--borde); border-radius: var(--radio); }
        .pasos li::before {
            counter-increment: paso;
            content: counter(paso);
            position: absolute;
            left: 16px;
            top: 14px;
            width: 28px;
            height: 28px;
            line-height: 28px;
            text-align: center;
            font-weight: bold;
            color: var(--blanco);
            background: var(--verde);
            border-radius: 50%;
        }
        .pasos strong { display: block; margin-bottom: 4px; }
        .pasos span { color: var(--texto-suave); font-size: 14px; }
        .pie-pagina { margin: 32px 0 8px; text-align: center; font-size: 14px; color: var(--texto-suave); }

        dl.detalle { display: grid; grid-template-columns: max-content 1fr; gap: 8px 16px; margin: 0; }
        dl.detalle dt { font-weight: bold; }
        dl.detalle dd { margin: 0; overflow-wrap: anywhere; }
        .fotos { display: flex; flex-wrap: wrap; gap: 12px; margin: 0; padding: 0; list-style: none; }
        .fotos img { display: block; width: 160px; height: 120px; object-fit: cover; border-radius: 4px; border: 1px solid var(--borde); }
        .puntuacion { margin: 0 0 14px; padding: 0; border: 0; }
        .puntuacion legend { padding: 0; margin-bottom: 6px; font-weight: bold; }
        .puntuacion .opciones { display: flex; flex-wrap: wrap; gap: 8px 16px; }
        .puntuacion label { display: inline-flex; align-items: center; gap: 6px; cursor: pointer; }
        .estrellas { color: var(--estrella); letter-spacing: 2px; font-size: 20px; }

        @media (max-width: 560px) {
            .contenido { margin: 16px auto; }
            .tarjeta { padding: 16px; }
            .portada { padding: 28px 16px; }
            .portada h1 { font-size: 24px; }
            .portada p { font-size: 16px; }
            dl.detalle { grid-template-columns: 1fr; gap: 2px; }
            dl.detalle dd { margin-bottom: 8px; }

            /* En el celular, cada fila de una tabla .tabla-responsiva se ve como una
               tarjeta y cada celda muestra su título (atributo data-label). */
            .tabla-responsiva thead { display: none; }
            .tabla-responsiva tr { display: block; margin-bottom: 12px; border: 1px solid var(--borde); border-radius: var(--radio); }
            .tabla-responsiva td { display: flex; justify-content: space-between; gap: 12px; text-align: right; }
            .tabla-responsiva td::before { content: attr(data-label); font-weight: bold; text-align: left; }
            .tabla-responsiva td:last-child { border-bottom: 0; }
        }
    </style>
</head>
<body>
    <header class="barra">
        <a class="marca" href="{{ auth('ciudadano')->check() ? route('panel') : url('/') }}">NOPAD</a>

        {{-- Con sesión: nombre, rol y Cerrar sesión. Sin sesión: Iniciar sesión y Registrarme (sin repetir el de la página actual). --}}
        <nav class="sesion" aria-label="Cuenta">
            @auth('ciudadano')
                <span>
                    {{ auth('ciudadano')->user()->nombre_ciudadano }}
                    @if (auth('ciudadano')->user()->nombreRol())
                        <span class="rol">· {{ auth('ciudadano')->user()->nombreRol() }}</span>
                    @endif
                </span>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="boton claro pequeno">Cerrar sesión</button>
                </form>
            @else
                @unless (request()->routeIs('login'))
                    <a href="{{ route('login') }}">Iniciar sesión</a>
                @endunless
                @unless (request()->routeIs('registro.create'))
                    <a href="{{ route('registro.create') }}" class="boton claro pequeno">Registrarme</a>
                @endunless
            @endauth
        </nav>
    </header>

    <main class="contenido">
        {{-- Mensaje que dejan los controllers con ->with('success', ...) tras guardar algo. --}}
        @if (session('success'))
            <p class="alerta exito">{{ session('success') }}</p>
        @endif

        {{-- Aviso neutro: ni éxito ni error (por ejemplo, al abrir GET /logout). --}}
        @if (session('aviso'))
            <p class="alerta aviso">{{ session('aviso') }}</p>
        @endif

        @yield('contenido')
    </main>
</body>
</html>
