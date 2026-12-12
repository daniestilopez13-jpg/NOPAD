{{--
    Página única de errores (GET /error/{codigo}), la arma ErrorController.

    No usa layouts.app a propósito: así se muestra aunque falle algo del layout
    o de la sesión. Recibe: $codigo, $titulo, $mensaje, $es5xx, $referencia
    (solo en errores 5xx, para buscar en el log) y $volver (enlace de regreso).
--}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $codigo }} - {{ $titulo }} | NOPAD</title>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: Arial, Helvetica, sans-serif;
            background: #eef6ee;
            color: #1f2d1f;
        }
        .tarjeta {
            width: 100%;
            max-width: 480px;
            margin: 16px;
            padding: 32px;
            text-align: center;
            background: #ffffff;
            border-top: 6px solid #2e7d32;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
        }
        .codigo { margin: 0; font-size: 64px; font-weight: bold; color: #2e7d32; }
        h1 { margin: 8px 0 12px; font-size: 24px; }
        .mensaje { margin: 0 0 16px; line-height: 1.5; }
        .referencia { margin: 0 0 4px; font-size: 14px; }
        .ayuda { margin: 0 0 16px; font-size: 13px; color: #5b6b5b; }
        .boton {
            display: inline-block;
            margin-top: 8px;
            padding: 10px 24px;
            background: #2e7d32;
            color: #ffffff;
            text-decoration: none;
            border-radius: 4px;
        }
        .boton:hover { background: #256528; }
    </style>
</head>
<body>
    <main class="tarjeta">
        <p class="codigo">{{ $codigo }}</p>
        <h1>{{ $titulo }}</h1>
        <p class="mensaje">{{ $mensaje }}</p>

        @if ($es5xx && $referencia)
            <p class="referencia">Referencia: <strong>{{ $referencia }}</strong></p>
            <p class="ayuda">Si el problema continúa, informa esta referencia al administrador.</p>
        @endif

        <a class="boton" href="{{ $volver }}">Volver</a>
    </main>
</body>
</html>
