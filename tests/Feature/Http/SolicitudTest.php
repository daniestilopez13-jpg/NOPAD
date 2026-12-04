<?php

/*
|--------------------------------------------------------------------------
| Pruebas HTTP de SolicitudController (solicitudes del ciudadano)
|--------------------------------------------------------------------------
|
| No usan MySQL: los Services se reemplazan por mocks y el ciudadano con
| sesión es un modelo en memoria (id 99). Las reglas de negocio ya las
| prueban los tests de los Services.
|
|   php artisan test --filter=SolicitudTest
|
*/

use App\Models\EvidenciasCiudadano;
use App\Models\Residuo;
use App\Models\Solicitud;
use App\Services\EvidenciasCiudadanoService;
use App\Services\ResiduoService;
use App\Services\SolicitudService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Mockery\MockInterface;

beforeEach(function () {
    // Las listas del formulario (tipo de residuo) salen del Service.
    $this->mock(ResiduoService::class, function (MockInterface $mock) {
        $mock->shouldReceive('listar')->andReturn(new Collection([
            (new Residuo)->forceFill(['id_tipo_residuo' => 1, 'nombre_tipo_residuo' => 'Ordinarios']),
            (new Residuo)->forceFill(['id_tipo_residuo' => 2, 'nombre_tipo_residuo' => 'Especiales']),
        ]));
    });

    // El detalle pide el peso de las fotos guardadas (para el aviso del navegador).
    $this->mock(EvidenciasCiudadanoService::class, function (MockInterface $mock) {
        $mock->shouldReceive('bytesGuardados')->andReturn(0)->byDefault();
    });
});

/** Solicitud en memoria con las relaciones que usan las vistas. */
function solicitudVista(array $cambios = []): Solicitud
{
    $solicitud = (new Solicitud)->forceFill(array_merge([
        'id_solicitud' => 5,
        'id_ciudadano' => 99,
        'id_residuo' => 1,
        'fecha_reporte' => '2026-12-01',
        'hora_reporte' => '08:30:00',
        'direccion' => 'Calle 60 # 5-10',
        'upz' => 'Chapinero',
        'descripcion' => 'Escombros en la esquina',
        'prioridad' => 'media',
        'estado_solicitud' => 'pendiente',
    ], $cambios));

    $solicitud->setRelation('residuo', (new Residuo)->forceFill(['nombre_tipo_residuo' => 'Especiales']));
    $solicitud->setRelation('evidencias', new Collection);
    $solicitud->setRelation('tramites', new Collection);

    return $solicitud;
}

/** Datos válidos del formulario de solicitud. */
function formularioSolicitud(array $cambios = []): array
{
    return array_merge([
        'id_residuo' => 2,
        'direccion' => 'Calle 60 # 5-10',
        'upz' => 'Chapinero',
        'descripcion' => 'Escombros en la esquina',
    ], $cambios);
}

// ---------------------------------------------------------------------------
// Acceso
// ---------------------------------------------------------------------------

test('sin sesión, las solicitudes mandan al login', function () {
    $this->get(route('solicitudes.index'))->assertRedirect(route('login'));
});

test('otros roles no entran a las solicitudes del ciudadano (403)', function (string $rol) {
    $this->actingAs(ciudadanoConRol($rol), 'ciudadano')
        ->get(route('solicitudes.index'))
        ->assertRedirect(route('error', 403));
})->with(['gestor', 'operativo', 'administrador']);

test('un id que no es número no existe (404)', function () {
    $this->actingAs(ciudadanoConRol(), 'ciudadano')
        ->get('/solicitudes/abc')
        ->assertRedirect(route('error', 404));
});

// ---------------------------------------------------------------------------
// index, create y show
// ---------------------------------------------------------------------------

test('lista solo las solicitudes del ciudadano con sesión', function () {
    $this->mock(SolicitudService::class, function (MockInterface $mock) {
        $mock->shouldReceive('listarPorCiudadano')->once()->with(99)
            ->andReturn(new Collection([solicitudVista()]));
    });

    $this->actingAs(ciudadanoConRol(), 'ciudadano')
        ->get(route('solicitudes.index'))
        ->assertOk()
        ->assertSee('Mis solicitudes')
        ->assertSee('Tienes 1 solicitud.')
        ->assertSee('N.º de solicitud')
        ->assertSee('data-label="Dirección"', false)
        ->assertSee('Ver detalle')
        ->assertSee('Calle 60 # 5-10')
        ->assertSee('01/12/2026');
});

test('el formulario de crear muestra las UPZ de config y la opción vacía', function () {
    $respuesta = $this->actingAs(ciudadanoConRol(), 'ciudadano')
        ->get(route('solicitudes.create'))
        ->assertOk()
        ->assertSee('Seleccione una zona')
        ->assertSee('enctype="multipart/form-data"', false)
        ->assertSee('name="archivos[]"', false);

    foreach (config('nopad.upz_chapinero') as $upz) {
        $respuesta->assertSee($upz);
    }
});

test('muestra el detalle de una solicitud propia con Editar y Cancelar si está pendiente', function () {
    $this->mock(SolicitudService::class, function (MockInterface $mock) {
        $mock->shouldReceive('obtenerDelCiudadano')->once()->with(5, 99)->andReturn(solicitudVista());
    });

    $this->actingAs(ciudadanoConRol(), 'ciudadano')
        ->get(route('solicitudes.show', 5))
        ->assertOk()
        ->assertSee('Solicitud #5')
        ->assertSee('Editar')
        ->assertSee('Cancelar solicitud')
        ->assertSee('name="_method" value="DELETE"', false)
        ->assertSee('Fotos (0 de 3)');
});

test('el campo de fotos del detalle lleva los límites y lo ya guardado para el aviso del navegador', function () {
    $this->mock(SolicitudService::class, function (MockInterface $mock) {
        $solicitud = solicitudVista();
        $solicitud->setRelation('evidencias', new Collection([new EvidenciasCiudadano(['ruta_archivo' => 'evidencias/ciudadano/a.jpg'])]));
        $mock->shouldReceive('obtenerDelCiudadano')->andReturn($solicitud);
    });
    $this->mock(EvidenciasCiudadanoService::class, function (MockInterface $mock) {
        $mock->shouldReceive('bytesGuardados')->once()->with(5)->andReturn(1234);
    });

    $this->actingAs(ciudadanoConRol(), 'ciudadano')
        ->get(route('solicitudes.show', 5))
        ->assertOk()
        ->assertSee('data-max-fotos="3"', false)
        ->assertSee('data-max-bytes="'.(20 * 1024 * 1024).'"', false)
        ->assertSee('data-fotos-guardadas="1"', false)
        ->assertSee('data-bytes-guardados="1234"', false)
        ->assertSee('Fotos (1 de 3)');
});

test('al crear, la ayuda de fotos dice "hasta 3 fotos"', function () {
    $this->actingAs(ciudadanoConRol(), 'ciudadano')
        ->get(route('solicitudes.create'))
        ->assertOk()
        ->assertSee('Puedes subir hasta 3 fotos, jpg o png.')
        ->assertDontSee('fotos más')
        ->assertSee('data-fotos-guardadas="0"', false)
        ->assertSee('data-bytes-guardados="0"', false);
});

test('en el detalle con 1 foto guardada, la ayuda dice "2 fotos más"', function () {
    $this->mock(SolicitudService::class, function (MockInterface $mock) {
        $solicitud = solicitudVista();
        $solicitud->setRelation('evidencias', new Collection([new EvidenciasCiudadano(['ruta_archivo' => 'evidencias/ciudadano/a.jpg'])]));
        $mock->shouldReceive('obtenerDelCiudadano')->andReturn($solicitud);
    });

    $this->actingAs(ciudadanoConRol(), 'ciudadano')
        ->get(route('solicitudes.show', 5))
        ->assertOk()
        ->assertSee('Puedes subir 2 fotos más, jpg o png.')
        ->assertDontSee('Puedes subir hasta');
});

test('en el detalle sin fotos, la ayuda dice "hasta 3 fotos"', function () {
    $this->mock(SolicitudService::class, function (MockInterface $mock) {
        $mock->shouldReceive('obtenerDelCiudadano')->andReturn(solicitudVista());
    });

    $this->actingAs(ciudadanoConRol(), 'ciudadano')
        ->get(route('solicitudes.show', 5))
        ->assertOk()
        ->assertSee('Puedes subir hasta 3 fotos, jpg o png.')
        ->assertDontSee('fotos más');
});

test('una solicitud que no está pendiente no muestra Editar ni Cancelar', function () {
    $this->mock(SolicitudService::class, function (MockInterface $mock) {
        $mock->shouldReceive('obtenerDelCiudadano')->andReturn(solicitudVista(['estado_solicitud' => 'en_proceso']));
    });

    $this->actingAs(ciudadanoConRol(), 'ciudadano')
        ->get(route('solicitudes.show', 5))
        ->assertOk()
        ->assertDontSee('Cancelar solicitud')
        ->assertDontSee(route('solicitudes.edit', 5));
});

test('la solicitud de otro ciudadano va a la página 403', function () {
    $this->mock(SolicitudService::class, function (MockInterface $mock) {
        $mock->shouldReceive('obtenerDelCiudadano')
            ->andThrow(new AuthorizationException('No tienes permiso para ver esta solicitud.'));
    });

    $this->actingAs(ciudadanoConRol(), 'ciudadano')
        ->get(route('solicitudes.show', 5))
        ->assertRedirect(route('error', 403))
        ->assertSessionHas('mensaje_error', 'No tienes permiso para ver esta solicitud.');
});

// ---------------------------------------------------------------------------
// store
// ---------------------------------------------------------------------------

test('registra la solicitud con el ciudadano de la sesión y sin fotos', function () {
    $this->mock(SolicitudService::class, function (MockInterface $mock) {
        $mock->shouldReceive('registrar')->once()
            ->with([
                'id_residuo' => 2,
                'direccion' => 'Calle 60 # 5-10',
                'upz' => 'Chapinero',
                'descripcion' => 'Escombros en la esquina',
                'id_ciudadano' => 99,
            ])
            ->andReturn(solicitudVista());
    });
    $this->mock(EvidenciasCiudadanoService::class, function (MockInterface $mock) {
        $mock->shouldNotReceive('agregarVarias');
    });

    $this->actingAs(ciudadanoConRol(), 'ciudadano')
        ->post(route('solicitudes.store'), formularioSolicitud())
        ->assertRedirect(route('solicitudes.show', 5))
        ->assertSessionHas('success', 'Tu solicitud quedó registrada.');
});

test('el formulario no puede cambiar el ciudadano, el estado ni la prioridad', function () {
    $this->mock(SolicitudService::class, function (MockInterface $mock) {
        $mock->shouldReceive('registrar')->once()
            ->with(Mockery::on(fn (array $d) => $d['id_ciudadano'] === 99
                && ! array_key_exists('estado_solicitud', $d)
                && ! array_key_exists('prioridad', $d)))
            ->andReturn(solicitudVista());
    });

    $this->actingAs(ciudadanoConRol(), 'ciudadano')
        ->post(route('solicitudes.store'), formularioSolicitud([
            'id_ciudadano' => 1,
            'estado_solicitud' => 'cerrada',
            'prioridad' => 'alta',
        ]))
        ->assertRedirect(route('solicitudes.show', 5));
});

test('registra la solicitud y sube sus fotos con el id que devuelve', function () {
    $this->mock(SolicitudService::class, function (MockInterface $mock) {
        $mock->shouldReceive('registrar')->once()->andReturn(solicitudVista(['id_solicitud' => 12]));
    });
    $this->mock(EvidenciasCiudadanoService::class, function (MockInterface $mock) {
        $mock->shouldReceive('agregarVarias')->once()
            ->with(12, 99, Mockery::on(fn (array $archivos) => count($archivos) === 2))
            ->andReturn(new Collection);
    });

    $this->actingAs(ciudadanoConRol(), 'ciudadano')
        ->post(route('solicitudes.store'), formularioSolicitud([
            'archivos' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.png')],
        ]))
        ->assertRedirect(route('solicitudes.show', 12));
});

test('si las fotos fallan en el Service, vuelve al formulario con el error', function () {
    $this->mock(SolicitudService::class, function (MockInterface $mock) {
        $mock->shouldReceive('registrar')->once()->andReturn(solicitudVista());
    });
    $this->mock(EvidenciasCiudadanoService::class, function (MockInterface $mock) {
        $mock->shouldReceive('agregarVarias')->andThrow(ValidationException::withMessages([
            'archivo' => 'Las fotos de una solicitud no pueden pesar más de 20 MB en total.',
        ]));
    });

    $this->actingAs(ciudadanoConRol(), 'ciudadano')
        ->from(route('solicitudes.create'))
        ->post(route('solicitudes.store'), formularioSolicitud([
            'archivos' => [UploadedFile::fake()->image('a.jpg')],
        ]))
        ->assertRedirect(route('solicitudes.create'))
        ->assertSessionHasErrors(['archivo' => 'Las fotos de una solicitud no pueden pesar más de 20 MB en total.'])
        ->assertSessionHasInput('direccion', 'Calle 60 # 5-10');
});

test('rechaza el formulario sin llamar a los Services', function (array $cambios, string $campo, string $mensaje) {
    $this->mock(SolicitudService::class, function (MockInterface $mock) {
        $mock->shouldNotReceive('registrar');
    });

    $this->actingAs(ciudadanoConRol(), 'ciudadano')
        ->from(route('solicitudes.create'))
        ->post(route('solicitudes.store'), formularioSolicitud($cambios))
        ->assertRedirect(route('solicitudes.create'))
        ->assertSessionHasErrors([$campo => $mensaje]);
})->with([
    'sin UPZ' => [['upz' => ''], 'upz', 'Elige la UPZ.'],
    'UPZ fuera de la lista' => [['upz' => 'Chapinero Central'], 'upz', 'Elige una UPZ de la lista.'],
    'sin tipo de residuo' => [['id_residuo' => ''], 'id_residuo', 'Elige el tipo de residuo.'],
    'sin dirección' => [['direccion' => ''], 'direccion', 'Escribe la dirección.'],
    'descripción larga' => [['descripcion' => str_repeat('a', 251)], 'descripcion', 'La descripción no puede tener más de 250 caracteres.'],
    '4 fotos' => [
        ['archivos' => array_map(fn () => UploadedFile::fake()->image('f.jpg'), range(1, 4))],
        'archivos', 'Las fotos pesan demasiado. Máximo 3 fotos y 20 MB en total.',
    ],
    'más de 20 MB en total' => [
        ['archivos' => [UploadedFile::fake()->image('a.jpg')->size(10240), UploadedFile::fake()->image('b.jpg')->size(10241)]],
        'archivos', 'Las fotos pesan demasiado. Máximo 3 fotos y 20 MB en total.',
    ],
    'archivo que no es foto' => [
        ['archivos' => [UploadedFile::fake()->create('documento.pdf', 10)]],
        'archivos.0', 'Las fotos deben ser jpg o png.',
    ],
]);

// ---------------------------------------------------------------------------
// edit, update y destroy
// ---------------------------------------------------------------------------

test('el formulario de editar usa PUT y trae los datos de la solicitud', function () {
    $this->mock(SolicitudService::class, function (MockInterface $mock) {
        $mock->shouldReceive('obtenerDelCiudadano')->once()->with(5, 99)->andReturn(solicitudVista());
    });

    $this->actingAs(ciudadanoConRol(), 'ciudadano')
        ->get(route('solicitudes.edit', 5))
        ->assertOk()
        ->assertSee('name="_method" value="PUT"', false)
        ->assertSee('value="Calle 60 # 5-10"', false)
        ->assertSee('<option value="Chapinero" selected>', false);
});

test('actualiza la solicitud propia con PUT', function () {
    $this->mock(SolicitudService::class, function (MockInterface $mock) {
        $mock->shouldReceive('actualizarDelCiudadano')->once()
            ->with(5, 99, formularioSolicitud(['upz' => 'Pardo Rubio']))
            ->andReturn(solicitudVista());
    });

    $this->actingAs(ciudadanoConRol(), 'ciudadano')
        ->put(route('solicitudes.update', 5), formularioSolicitud(['upz' => 'Pardo Rubio']))
        ->assertRedirect(route('solicitudes.show', 5))
        ->assertSessionHas('success', 'La solicitud quedó actualizada.');
});

test('si la solicitud ya no está pendiente, vuelve con el mensaje del Service', function () {
    $this->mock(SolicitudService::class, function (MockInterface $mock) {
        $mock->shouldReceive('actualizarDelCiudadano')->andThrow(ValidationException::withMessages([
            'estado_solicitud' => 'Solo se puede modificar una solicitud pendiente.',
        ]));
    });

    $this->actingAs(ciudadanoConRol(), 'ciudadano')
        ->from(route('solicitudes.edit', 5))
        ->put(route('solicitudes.update', 5), formularioSolicitud())
        ->assertRedirect(route('solicitudes.edit', 5))
        ->assertSessionHasErrors(['estado_solicitud' => 'Solo se puede modificar una solicitud pendiente.']);
});

test('cancela la solicitud con DELETE (borrado lógico)', function () {
    $this->mock(SolicitudService::class, function (MockInterface $mock) {
        $mock->shouldReceive('cancelar')->once()->with(5, 99)->andReturn(solicitudVista(['estado_solicitud' => 'cancelada']));
    });

    $this->actingAs(ciudadanoConRol(), 'ciudadano')
        ->delete(route('solicitudes.destroy', 5))
        ->assertRedirect(route('solicitudes.index'))
        ->assertSessionHas('success', 'La solicitud quedó cancelada.');
});
