<?php

/*
|--------------------------------------------------------------------------
| Parámetros de negocio de NOPAD
|--------------------------------------------------------------------------
| Valores que los Services leen con config('nopad.clave'). Si en tu base de
| datos son otros, se cambian en el .env sin tocar el código. Después de
| cambiar el .env, ejecuta: php artisan config:clear
*/

return [
    // t_ciudadano.estado_ciudadano y t_rol.estado_rol (0/1).
    'estado_activo' => (int) env('NOPAD_ESTADO_ACTIVO', 1),
    'estado_inactivo' => (int) env('NOPAD_ESTADO_INACTIVO', 0),

    // ids de t_rol.
    'rol_ciudadano_id' => (int) env('NOPAD_ROL_CIUDADANO_ID', 1),
    'rol_gestor_id' => (int) env('NOPAD_ROL_GESTOR_ID', 2),
    'rol_administrador_id' => (int) env('NOPAD_ROL_ADMINISTRADOR_ID', 3),
    'rol_operativo_id' => (int) env('NOPAD_ROL_OPERATIVO_ID', 4),

    // Login: intentos fallidos permitidos y segundos de espera al superarlos.
    'login_max_intentos' => 5,
    'login_bloqueo_segundos' => 60,

    // t_solicitud.estado_solicitud
    'estado_solicitud' => [
        'pendiente' => 'pendiente',
        'en_proceso' => 'en_proceso',
        'atendida' => 'atendida',
        'cerrada' => 'cerrada',
        'cancelada' => 'cancelada',
    ],

    // t_tramite.estado_tramite
    'estado_tramite' => [
        'asignado' => 'asignado',
        'en_ejecucion' => 'en_ejecucion',
        'finalizado' => 'finalizado',
        'cancelado' => 'cancelado',
    ],

    // t_solicitud.prioridad. Al registrar queda en 'media'; después se
    // recalcula según las horas transcurridas desde la creación:
    //   hasta 12 h = baja, hasta 24 h = media, más de 24 h = alta (36 h o más también).
    // Se recalcula sola cada hora con el comando nopad:recalcular-prioridades.
    'prioridad' => [
        'baja' => 'baja',
        'media' => 'media',
        'alta' => 'alta',
    ],
    'prioridad_defecto' => 'media',
    'prioridad_baja_horas' => 12,
    'prioridad_media_horas' => 24,

    'solicitud_descripcion_max' => 250,

    // UPZ de la localidad de Chapinero. t_solicitud.upz debe ser una de estas (obligatoria).
    'upz_chapinero' => [
        'El Refugio',
        'San Isidro-Patios',
        'Pardo Rubio',
        'Chicó Lago',
        'Chapinero',
    ],

    // Plazo máximo de un trámite (horas desde fecha_creacion).
    'tramite_plazo_horas' => 36,

    // Reporte de solicitudes (gestor y administrador): rango máximo entre
    // las dos fechas, contando ambas, y filas por página en la pantalla.
    'reporte_max_dias' => 366,
    'reporte_por_pagina' => 20,
    // El PDF se arma completo en memoria y dompdf tarda unos 30 ms por fila
    // (unos 7 s con 200). Las filas que pasen del tope van solo en el Excel.
    'reporte_pdf_max_filas' => 200,

    // t_calificacion_servicio
    'calificacion_min' => 1,
    'calificacion_max' => 5,
    'calificacion_comentario_max' => 300,

    // Tipos de residuo (solo hay dos) y la empresa que los atiende por defecto.
    'residuo' => [
        'ordinarios' => env('NOPAD_RESIDUO_ORDINARIOS', 'Ordinarios'),
        'especiales' => env('NOPAD_RESIDUO_ESPECIALES', 'Especiales'),
    ],
    'empresa_defecto' => [
        'ordinarios' => env('NOPAD_EMPRESA_ORDINARIOS', 'PromoAmbiental'),
        'especiales' => env('NOPAD_EMPRESA_ESPECIALES', 'AguasdeBogota'),
    ],

    // Evidencias (fotos del ciudadano y de la empresa).
    'evidencia_extensiones' => ['jpg', 'png'], // un .jpeg se detecta como jpg
    'evidencia_max_bytes' => 20 * 1024 * 1024, // 20 MB por foto (fotos de la empresa en el trámite).
    // Fotos del ciudadano: límites para el ACUMULADO de cada solicitud (las ya guardadas + las nuevas).
    'evidencias_ciudadano_max_fotos' => 3,
    'evidencias_ciudadano_max_bytes_total' => 20 * 1024 * 1024, // 20 MB en total; se acepta hasta ese tamaño.
    'evidencia_descripcion_max' => 250,
    'evidencia_tipo' => 'imagen',
    'evidencias_disco' => env('NOPAD_EVIDENCIAS_DISCO', 'public'),
    'evidencias_ciudadano_dir' => 'evidencias/ciudadano',
    'evidencias_tramite_dir' => 'evidencias/tramite',
];
