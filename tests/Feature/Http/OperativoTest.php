<?php

/*
|--------------------------------------------------------------------------
| Pruebas HTTP del módulo operativo (trámites de la empresa)
|--------------------------------------------------------------------------
|
| Sin MySQL: los Services son mocks y el operativo con sesión es un modelo en
| memoria (id 99). Las reglas de negocio (rol activo, pasos de estado, fecha de
| la foto) ya las prueban TramiteServiceTest y EvidenciasTramiteServiceTest.
|
| Requieren las rutas operativo.* en routes/web.php.
|
|   php artisan test --filter=OperativoTest
|
*/

use App\Models\EmpresaRecolectora;
use App\Models\EvidenciasTramite;
use App\Models\Residuo;
use App\Models\Solicitud;
use App\Models\Tramite;
use App\Services\EvidenciasTramiteService;
use App\Services\TramiteService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Mockery\MockInterface;
use Tests\TestCase;

/** Solicitud en memoria con lo que usan las vistas del operativo. */
function solicitudOperativo(int $id = 5, string $estado = 'en_proceso'): Solicitud
{
    $solicitud = (new Solicitud)->forceFill([
        'id_solicitud' => $id,
        'id_ciudadano' => 10,
        'id_residuo' => 1,
        'fecha_reporte' => '2026-12-01',
        'hora_reporte' => '08:30:00',
        'direccion' => 'Calle 60 # 5-10',
        'upz' => 'Pardo Rubio',
        'descripcion' => 'Bolsas en la esquina',
        'prioridad' => 'alta',
        'estado_solicitud' => $estado,
    ]);

    $solicitud->setRelation('residuo', (new Residuo)->forceFill(['nombre_tipo_residuo' => 'Ordinarios']));

    return $solicitud;
}

/** Trámite en memoria (con su solicitud, empresa y fotos). */
function tramiteOperativo(string $estado = 'asignado', int $id = 7, array $fotos = []): Tramite
{
    $tramite = (new Tramite)->forceFill([
        'id_tramite' => $id,
        'id_solicitud' => 5,
        'id_empresas' => 1,
        'observaciones' => 'Llevar bolsas grandes',
        'fecha_creacion' => '2026-12-01 09:00:00',
        'fecha_limite' => '2026-12-02 21:00:00',
        'estado_tramite' => $estado,
    ]);

    $tramite->setRelation('solicitud', solicitudOperativo());
    $tramite->setRelation('empresa', (new EmpresaRecolectora)->forceFill([
        'id_empresas' => 1,
        'nombre' => 'PromoAmbiental',
    ]));
    $tramite->setRelation('evidencias', new Collection($fotos));

    return $tramite;
}

/** Hace que el detalle del trámite 7 devuelva el trámite indicado. */
function detalleTramiteOperativo(Tramite $tramite): void
{
    test()->mock(TramiteService::class, function (MockInterface $mock) use ($tramite) {
        $mock->shouldReceive('obtener')->with(7)->andReturn($tramite);
    });
}

function operativoConSesion(): TestCase
{
    return test()->actingAs(ciudadanoConRol('operativo'), 'ciudadano');
}

// ---------------------------------------------------------------------------
// Acceso
// ---------------------------------------------------------------------------

test('sin sesión, las pantallas del operativo mandan al login', function () {
    $this->get(route('operativo.tramites.index'))->assertRedirect(route('login'));
    $this->get(route('operativo.tramites.show', 7))->assertRedirect(route('login'));
    $this->patch(route('operativo.tramites.estado', 7), ['estado_tramite' => 'en_ejecucion'])
        ->assertRedirect(route('login'));
    $this->post(route('operativo.tramites.evidencias.store', 7))->assertRedirect(route('login'));
});

test('otros roles no entran al operativo (403)', function (string $rol) {
    $this->mock(TramiteService::class)->shouldNotReceive('cambiarEstado');
    $this->mock(EvidenciasTramiteService::class)->shouldNotReceive('agregar');

    $sesion = $this->actingAs(ciudadanoConRol($rol), 'ciudadano');

    $sesion->get(route('operativo.tramites.index'))->assertRedirect(route('error', 403));
    $sesion->get(route('operativo.tramites.show', 7))->assertRedirect(route('error', 403));
    $sesion->patch(route('operativo.tramites.estado', 7), ['estado_tramite' => 'en_ejecucion'])
        ->assertRedirect(route('error', 403));
    $sesion->post(route('operativo.tramites.evidencias.store', 7))->assertRedirect(route('error', 403));
})->with(['ciudadano', 'gestor', 'administrador']);

// ---------------------------------------------------------------------------
// Bandeja
// ---------------------------------------------------------------------------

test('la bandeja lista los trámites en curso que entrega el Service', function () {
    $this->mock(TramiteService::class, function (MockInterface $mock) {
        $mock->shouldReceive('listarVigentes')->once()
            ->andReturn(new Collection([tramiteOperativo('en_ejecucion', 7), tramiteOperativo('asignado', 9)]));
    });

    operativoConSesion()
        ->get(route('operativo.tramites.index'))
        ->assertOk()
        ->assertSee('Trámites en curso')
        ->assertSee('PromoAmbiental')
        ->assertSee('Pardo Rubio')
        ->assertSee('en ejecucion')
        ->assertSeeInOrder([
            route('operativo.tramites.show', 7),
            route('operativo.tramites.show', 9),
        ], false);
});

test('la tabla de la bandeja es responsiva y nombra la columna de acciones', function () {
    $this->mock(TramiteService::class, function (MockInterface $mock) {
        $mock->shouldReceive('listarVigentes')->andReturn(new Collection([tramiteOperativo('asignado', 7)]));
    });

    operativoConSesion()
        ->get(route('operativo.tramites.index'))
        ->assertOk()
        ->assertSee('<table class="tabla-responsiva">', false)
        ->assertSee('<th><span class="sr-only">Acciones</span></th>', false)
        ->assertSee('<td data-label="Trámite">7</td>', false)
        ->assertSee('<td data-label="UPZ">Pardo Rubio</td>', false)
        ->assertSee('<td data-label="Empresa">PromoAmbiental</td>', false);
});

test('la bandeja vacía lo dice', function () {
    $this->mock(TramiteService::class, function (MockInterface $mock) {
        $mock->shouldReceive('listarVigentes')->andReturn(new Collection);
    });

    operativoConSesion()
        ->get(route('operativo.tramites.index'))
        ->assertOk()
        ->assertSee('No hay trámites en curso.');
});

// ---------------------------------------------------------------------------
// Detalle
// ---------------------------------------------------------------------------

test('el detalle muestra la solicitud y la empresa del trámite', function () {
    detalleTramiteOperativo(tramiteOperativo('asignado'));

    operativoConSesion()
        ->get(route('operativo.tramites.show', 7))
        ->assertOk()
        ->assertSee('Trámite #7')
        ->assertSee('Calle 60 # 5-10')
        ->assertSee('Ordinarios')
        ->assertSee('PromoAmbiental')
        ->assertSee('Llevar bolsas grandes')
        ->assertSee('02/12/2026 21:00');
});

test('un trámite asignado se puede iniciar o cancelar, pero no finalizar', function () {
    detalleTramiteOperativo(tramiteOperativo('asignado'));

    operativoConSesion()
        ->get(route('operativo.tramites.show', 7))
        ->assertOk()
        ->assertSee('Iniciar trámite')
        ->assertSee('Cancelar trámite')
        ->assertDontSee('Finalizar trámite')
        ->assertSee('value="en_ejecucion"', false)
        ->assertSee('action="'.route('operativo.tramites.estado', 7).'"', false);
});

test('un trámite en ejecución se puede finalizar o cancelar, pero no iniciar', function () {
    detalleTramiteOperativo(tramiteOperativo('en_ejecucion'));

    operativoConSesion()
        ->get(route('operativo.tramites.show', 7))
        ->assertOk()
        ->assertSee('Finalizar trámite')
        ->assertSee('Cancelar trámite')
        ->assertDontSee('Iniciar trámite');
});

test('un trámite vigente muestra el formulario para subir una foto', function () {
    detalleTramiteOperativo(tramiteOperativo('en_ejecucion'));

    operativoConSesion()
        ->get(route('operativo.tramites.show', 7))
        ->assertOk()
        ->assertSee('Subir una foto')
        ->assertSee('action="'.route('operativo.tramites.evidencias.store', 7).'"', false)
        ->assertSee('enctype="multipart/form-data"', false)
        ->assertSee('name="archivo"', false)
        ->assertSee('name="descripcion"', false)
        ->assertSee('name="fecha_evidencia"', false);
});

test('la fecha de la foto es obligatoria en el formulario', function () {
    detalleTramiteOperativo(tramiteOperativo('en_ejecucion'));

    operativoConSesion()
        ->get(route('operativo.tramites.show', 7))
        ->assertOk()
        ->assertSee('<label for="fecha_evidencia">Fecha de la foto</label>', false)
        ->assertDontSee('Fecha de la foto (opcional)')
        ->assertSee('max="'.now()->toDateString().'" required>', false)
        ->assertSee('Día en que se tomó la foto.')
        ->assertDontSee('Si no la escribes, se usa la fecha de hoy.');
});

test('un trámite finalizado o cancelado no muestra botones ni formulario', function (string $estado) {
    detalleTramiteOperativo(tramiteOperativo($estado));

    operativoConSesion()
        ->get(route('operativo.tramites.show', 7))
        ->assertOk()
        ->assertDontSee('Cambiar el estado')
        ->assertDontSee('Subir una foto')
        ->assertDontSee('name="archivo"', false);
})->with(['finalizado', 'cancelado']);

test('el detalle lista las fotos que ya tiene el trámite', function () {
    $foto = (new EvidenciasTramite)->forceFill([
        'id_tramite' => 7,
        'ruta_archivo' => 'evidencias/tramite/antes.jpg',
        'fecha_evidencia' => '2026-12-02',
        'descripcion' => 'Antes de recoger',
    ]);
    detalleTramiteOperativo(tramiteOperativo('en_ejecucion', 7, [$foto]));

    operativoConSesion()
        ->get(route('operativo.tramites.show', 7))
        ->assertOk()
        ->assertSee('Fotos del trámite (1)')
        ->assertSee('evidencias/tramite/antes.jpg', false)
        ->assertSee('Antes de recoger');
});

test('sin fotos, el detalle lo dice', function () {
    detalleTramiteOperativo(tramiteOperativo('en_ejecucion'));

    operativoConSesion()
        ->get(route('operativo.tramites.show', 7))
        ->assertSee('Aún no hay fotos de este trámite.');
});

test('si la petición superó el límite de PHP, el detalle avisa que la foto pesa demasiado', function () {
    detalleTramiteOperativo(tramiteOperativo('en_ejecucion'));

    operativoConSesion()
        ->get(route('operativo.tramites.show', 7).'?fotos=pesadas')
        ->assertOk()
        ->assertSee('La foto pesa demasiado. Máximo 20 MB.');
});

test('un trámite que no existe responde 404', function () {
    $this->mock(TramiteService::class, function (MockInterface $mock) {
        $mock->shouldReceive('obtener')
            ->andThrow((new ModelNotFoundException)->setModel(Tramite::class, [7]));
    });

    operativoConSesion()
        ->get(route('operativo.tramites.show', 7))
        ->assertRedirect(route('error', 404));
});

// ---------------------------------------------------------------------------
// Cambiar el estado
// ---------------------------------------------------------------------------

test('cambia el estado con el operativo de la sesión y vuelve al detalle', function (string $estado, string $mensaje) {
    $this->mock(TramiteService::class, function (MockInterface $mock) use ($estado) {
        $mock->shouldReceive('cambiarEstado')->once()
            ->with(7, 99, $estado)                       // el id sale de la sesión
            ->andReturn(tramiteOperativo($estado));
    });

    operativoConSesion()
        ->patch(route('operativo.tramites.estado', 7), ['estado_tramite' => $estado])
        ->assertRedirect(route('operativo.tramites.show', 7))
        ->assertSessionHas('success', $mensaje);
})->with([
    'iniciar' => ['en_ejecucion', 'El trámite quedó en ejecución.'],
    'finalizar' => ['finalizado', 'El trámite quedó finalizado.'],
    'cancelar' => ['cancelado', 'El trámite quedó cancelado.'],
]);

test('rechaza un estado que no se puede elegir', function (array $datos, string $mensaje) {
    $this->mock(TramiteService::class)->shouldNotReceive('cambiarEstado');

    operativoConSesion()
        ->from(route('operativo.tramites.show', 7))
        ->patch(route('operativo.tramites.estado', 7), $datos)
        ->assertRedirect(route('operativo.tramites.show', 7))
        ->assertSessionHasErrors(['estado_tramite' => $mensaje]);
})->with([
    'sin estado' => [[], 'Elige el nuevo estado del trámite.'],
    'estado vacío' => [['estado_tramite' => ''], 'Elige el nuevo estado del trámite.'],
    'volver a asignado' => [['estado_tramite' => 'asignado'], 'Elige un estado válido.'],
    'estado inventado' => [['estado_tramite' => 'terminado'], 'Elige un estado válido.'],
]);

test('si el paso no está permitido, vuelve al detalle con el mensaje del Service', function () {
    $this->mock(TramiteService::class, function (MockInterface $mock) {
        $mock->shouldReceive('cambiarEstado')->andThrow(ValidationException::withMessages([
            'estado_tramite' => 'No se puede pasar el trámite de "asignado" a "finalizado".',
        ]));
    });

    operativoConSesion()
        ->from(route('operativo.tramites.show', 7))
        ->patch(route('operativo.tramites.estado', 7), ['estado_tramite' => 'finalizado'])
        ->assertRedirect(route('operativo.tramites.show', 7))
        ->assertSessionHasErrors(['estado_tramite' => 'No se puede pasar el trámite de "asignado" a "finalizado".']);
});

test('si quien actúa no es un operativo activo, responde 403', function () {
    $this->mock(TramiteService::class, function (MockInterface $mock) {
        $mock->shouldReceive('cambiarEstado')
            ->andThrow(new AuthorizationException('No tienes permiso para realizar esta acción.'));
    });

    operativoConSesion()
        ->patch(route('operativo.tramites.estado', 7), ['estado_tramite' => 'en_ejecucion'])
        ->assertRedirect(route('error', 403));
});

test('si el trámite no existe al cambiar el estado, responde 404', function () {
    $this->mock(TramiteService::class, function (MockInterface $mock) {
        $mock->shouldReceive('cambiarEstado')
            ->andThrow((new ModelNotFoundException)->setModel(Tramite::class, [7]));
    });

    operativoConSesion()
        ->patch(route('operativo.tramites.estado', 7), ['estado_tramite' => 'en_ejecucion'])
        ->assertRedirect(route('error', 404));
});

// ---------------------------------------------------------------------------
// Subir una foto
// ---------------------------------------------------------------------------

test('sube la foto con el operativo de la sesión y vuelve al detalle', function () {
    $this->mock(EvidenciasTramiteService::class, function (MockInterface $mock) {
        $mock->shouldReceive('agregar')->once()
            ->withArgs(fn (int $idTramite, int $idOperativo, UploadedFile $archivo, ?string $descripcion, ?string $fecha) => $idTramite === 7
                && $idOperativo === 99                      // sale de la sesión
                && $archivo->getClientOriginalName() === 'despues.jpg'
                && $descripcion === 'Después de recoger'
                && $fecha === '2026-12-02')
            ->andReturn(new EvidenciasTramite);
    });

    operativoConSesion()
        ->post(route('operativo.tramites.evidencias.store', 7), [
            'archivo' => UploadedFile::fake()->image('despues.jpg'),
            'descripcion' => 'Después de recoger',
            'fecha_evidencia' => '2026-12-02',
        ])
        ->assertRedirect(route('operativo.tramites.show', 7))
        ->assertSessionHas('success', 'Se agregó la foto al trámite.');
});

test('la descripción es opcional', function () {
    $this->mock(EvidenciasTramiteService::class, function (MockInterface $mock) {
        $mock->shouldReceive('agregar')->once()
            ->withArgs(fn (int $idTramite, int $idOperativo, UploadedFile $archivo, ?string $descripcion, ?string $fecha) => empty($descripcion) && $fecha === '2026-12-02')
            ->andReturn(new EvidenciasTramite);
    });

    operativoConSesion()
        ->post(route('operativo.tramites.evidencias.store', 7), [
            'archivo' => UploadedFile::fake()->image('foto.png'),
            'fecha_evidencia' => '2026-12-02',
        ])
        ->assertRedirect(route('operativo.tramites.show', 7))
        ->assertSessionHasNoErrors();
});

test('rechaza una foto inválida y vuelve al formulario sin llamar al Service', function (mixed $datos, string $campo, string $mensaje) {
    $this->mock(EvidenciasTramiteService::class)->shouldNotReceive('agregar');

    // Según la versión de Pest, el dataset llega ya resuelto o como función.
    $datos = $datos instanceof Closure ? $datos() : $datos;

    operativoConSesion()
        ->from(route('operativo.tramites.show', 7))
        ->post(route('operativo.tramites.evidencias.store', 7), $datos)
        ->assertRedirect(route('operativo.tramites.show', 7))
        ->assertSessionHasErrors([$campo => $mensaje]);
})->with([
    'sin foto' => [fn () => [], 'archivo', 'Elige una foto.'],
    'un pdf' => [fn () => ['archivo' => UploadedFile::fake()->create('acta.pdf', 50, 'application/pdf')], 'archivo', 'La foto debe ser jpg o png.'],
    'más de 20 MB' => [fn () => ['archivo' => UploadedFile::fake()->image('grande.jpg')->size(20481)], 'archivo', 'La foto no puede pesar más de 20 MB.'],
    'descripción de 251 caracteres' => [fn () => ['archivo' => UploadedFile::fake()->image('a.jpg'), 'descripcion' => str_repeat('a', 251)], 'descripcion', 'La descripción no puede superar 250 caracteres.'],
    'sin fecha' => [fn () => ['archivo' => UploadedFile::fake()->image('a.jpg')], 'fecha_evidencia', 'Escribe la fecha de la foto.'],
    'fecha vacía' => [fn () => ['archivo' => UploadedFile::fake()->image('a.jpg'), 'fecha_evidencia' => ''], 'fecha_evidencia', 'Escribe la fecha de la foto.'],
    'fecha con formato malo' => [fn () => ['archivo' => UploadedFile::fake()->image('a.jpg'), 'fecha_evidencia' => '02/12/2026'], 'fecha_evidencia', 'Escribe una fecha válida.'],
    'fecha futura' => [fn () => ['archivo' => UploadedFile::fake()->image('a.jpg'), 'fecha_evidencia' => now()->addDay()->toDateString()], 'fecha_evidencia', 'La fecha no puede ser futura.'],
]);

test('acepta una descripción de exactamente 250 caracteres', function () {
    $this->mock(EvidenciasTramiteService::class, function (MockInterface $mock) {
        $mock->shouldReceive('agregar')->once()->andReturn(new EvidenciasTramite);
    });

    operativoConSesion()
        ->post(route('operativo.tramites.evidencias.store', 7), [
            'archivo' => UploadedFile::fake()->image('a.jpg'),
            'descripcion' => str_repeat('a', 250),
            'fecha_evidencia' => '2026-12-02',
        ])
        ->assertSessionHasNoErrors();
});

test('si la fecha es anterior al trámite, vuelve al detalle con el mensaje del Service', function () {
    $this->mock(EvidenciasTramiteService::class, function (MockInterface $mock) {
        $mock->shouldReceive('agregar')->andThrow(ValidationException::withMessages([
            'fecha_evidencia' => 'La fecha de la evidencia no puede ser anterior a la fecha de creación del trámite.',
        ]));
    });

    operativoConSesion()
        ->from(route('operativo.tramites.show', 7))
        ->post(route('operativo.tramites.evidencias.store', 7), [
            'archivo' => UploadedFile::fake()->image('a.jpg'),
            'fecha_evidencia' => '2026-11-01',
        ])
        ->assertRedirect(route('operativo.tramites.show', 7))
        ->assertSessionHasErrors(['fecha_evidencia' => 'La fecha de la evidencia no puede ser anterior a la fecha de creación del trámite.']);
});

test('si el trámite ya no está vigente, no sube la foto y vuelve al detalle con el mensaje del Service', function () {
    $this->mock(EvidenciasTramiteService::class, function (MockInterface $mock) {
        $mock->shouldReceive('agregar')->once()->andThrow(ValidationException::withMessages([
            'estado_tramite' => 'Solo se pueden subir fotos a un trámite asignado o en ejecución.',
        ]));
    });

    operativoConSesion()
        ->from(route('operativo.tramites.show', 7))
        ->post(route('operativo.tramites.evidencias.store', 7), [
            'archivo' => UploadedFile::fake()->image('a.jpg'),
            'fecha_evidencia' => '2026-12-02',
        ])
        ->assertRedirect(route('operativo.tramites.show', 7))
        ->assertSessionHasErrors(['estado_tramite' => 'Solo se pueden subir fotos a un trámite asignado o en ejecución.'])
        ->assertSessionMissing('success');
});

test('si quien sube la foto no es un operativo activo, responde 403', function () {
    $this->mock(EvidenciasTramiteService::class, function (MockInterface $mock) {
        $mock->shouldReceive('agregar')
            ->andThrow(new AuthorizationException('No tienes permiso para realizar esta acción.'));
    });

    operativoConSesion()
        ->post(route('operativo.tramites.evidencias.store', 7), [
            'archivo' => UploadedFile::fake()->image('a.jpg'),
            'fecha_evidencia' => '2026-12-02',
        ])
        ->assertRedirect(route('error', 403));
});

test('si el trámite no existe al subir la foto, responde 404', function () {
    $this->mock(EvidenciasTramiteService::class, function (MockInterface $mock) {
        $mock->shouldReceive('agregar')
            ->andThrow((new ModelNotFoundException)->setModel(Tramite::class, [7]));
    });

    operativoConSesion()
        ->post(route('operativo.tramites.evidencias.store', 7), [
            'archivo' => UploadedFile::fake()->image('a.jpg'),
            'fecha_evidencia' => '2026-12-02',
        ])
        ->assertRedirect(route('error', 404));
});
