<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('titulo', 'Inicio') | NOPAD</title>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: Arial, Helvetica, sans-serif;
            background: #eef6ee;
            color: #1f2d1f;
        }
        .barra {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            padding: 12px 16px;
            background: #2e7d32;
            color: #ffffff;
        }
        .barra a { color: #ffffff; text-decoration: none; }
        .marca { font-size: 20px; font-weight: bold; }
        .sesion { display: flex; align-items: center; gap: 12px; }
        .sesion form { margin: 0; }
        .contenido { max-width: 880px; margin: 24px auto; padding: 0 16px; }
        .tarjeta {
            padding: 24px;
            background: #ffffff;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
        }
        .tarjeta.angosta { max-width: 440px; margin: 0 auto; }
        h1 { margin: 0 0 16px; font-size: 24px; }
        .alerta { margin: 0 0 16px; padding: 12px 16px; border-radius: 4px; }
        .alerta.exito { background: #e3f2e4; border-left: 4px solid #2e7d32; }
        .alerta.error { background: #fdecea; border-left: 4px solid #c62828; }
        .alerta ul { margin: 0; padding-left: 18px; }
        .campo { margin-bottom: 14px; }
        .campo label { display: block; margin-bottom: 4px; font-weight: bold; }
        .campo input, .campo select, .campo textarea {
            width: 100%;
            padding: 10px;
            font-size: 16px;
            font-family: inherit;
            background: #ffffff;
            border: 1px solid #a9b9a9;
            border-radius: 4px;
        }
        .campo textarea { min-height: 90px; resize: vertical; }
        .campo input:focus, .campo select:focus, .campo textarea:focus { outline: 2px solid #2e7d32; border-color: #2e7d32; }
        .campo .ayuda { margin: 4px 0 0; font-size: 13px; color: #5b6b5b; }
        .campo .error { margin: 4px 0 0; font-size: 14px; color: #c62828; }
        .boton {
            display: inline-block;
            padding: 10px 24px;
            font-size: 16px;
            background: #2e7d32;
            color: #ffffff;
            border: 0;
            border-radius: 4px;
            text-decoration: none;
            cursor: pointer;
        }
        .boton:hover { background: #256528; }
        .boton.claro { background: #ffffff; color: #2e7d32; }
        .boton.claro:hover { background: #e3f2e4; }
        .boton.peligro { background: #c62828; }
        .boton.peligro:hover { background: #a11f1f; }
        .boton.secundario { background: #ffffff; color: #2e7d32; border: 1px solid #2e7d32; }
        .boton.secundario:hover { background: #e3f2e4; }
        .pie { margin: 16px 0 0; text-align: center; }
        .pie a { color: #2e7d32; }
        .encabezado { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 16px; }
        .encabezado h1 { margin: 0; }
        .acciones { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 16px; }
        .acciones form { margin: 0; }
        .tabla-contenedor { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 10px 8px; text-align: left; border-bottom: 1px solid #dfe8df; }
        th { background: #f3f8f3; }
        td a { color: #2e7d32; }
        .etiqueta { display: inline-block; padding: 2px 8px; font-size: 13px; border-radius: 12px; background: #e3f2e4; }
        .etiqueta.cancelada { background: #eeeeee; color: #555555; }
        .etiqueta.alta { background: #fdecea; color: #a11f1f; }
        dl.detalle { display: grid; grid-template-columns: max-content 1fr; gap: 8px 16px; margin: 0; }
        dl.detalle dt { font-weight: bold; }
        dl.detalle dd { margin: 0; overflow-wrap: anywhere; }
        .fotos { display: flex; flex-wrap: wrap; gap: 12px; margin: 0; padding: 0; list-style: none; }
        .fotos img { display: block; width: 160px; height: 120px; object-fit: cover; border-radius: 4px; border: 1px solid #dfe8df; }
        h2 { margin: 24px 0 12px; font-size: 19px; }
        @media (max-width: 560px) {
            dl.detalle { grid-template-columns: 1fr; gap: 2px; }
            dl.detalle dd { margin-bottom: 8px; }
        }
    </style>
</head>
<body>
    <header class="barra">
        <a class="marca" href="{{ auth('ciudadano')->check() ? route('panel') : route('login') }}">NOPAD</a>

        @auth('ciudadano')
            <div class="sesion">
                <span>{{ auth('ciudadano')->user()->nombre_ciudadano }}</span>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="boton claro">Cerrar sesión</button>
                </form>
            </div>
        @endauth
    </header>

    <main class="contenido">
        @if (session('success'))
            <p class="alerta exito">{{ session('success') }}</p>
        @endif

        @yield('contenido')
    </main>
</body>
</html>
