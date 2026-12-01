<?php

/*
|--------------------------------------------------------------------------
| Pruebas de los 9 repositorios con MySQL REAL
|--------------------------------------------------------------------------
|
| Usan la base de datos db_nopad (la del .env), sin mocks: cada repositorio
| consulta MySQL de verdad.
|
| Cada prueba corre dentro de una transacción que se deshace al terminar
| (igual que LoginServiceTest), así que no queda ningún registro de prueba
| guardado. Los datos que cada prueba necesita los crea ella misma con
| nombres y correos únicos, y solo revisa esos registros, de modo que no
| depende de cuántos datos de ejemplo tenga la base.
|
| Requiere MySQL encendido, los dos scripts SQL ejecutados (con los 8
| triggers) y los datos base del script (roles y los dos tipos de residuo).
|
| Pertenecen al grupo "mysql":
|   php artisan test --filter=RepositoriosMysql
|   php artisan test --group=mysql
|   php artisan test --exclude-group=mysql   (para saltarlas)
|
*/

use App\Models\CalificacionServicio;
use App\Models\Ciudadano;
use App\Models\EmpresaRecolectora;
use App\Models\Residuo;
use App\Models\Rol;
use App\Models\Solicitud;
use App\Models\Tramite;
use App\Repositories\Contracts\CalificacionServicioRepositoryInterface;
use App\Repositories\Contracts\CiudadanoRepositoryInterface;
use App\Repositories\Contracts\EmpresaRecolectoraRepositoryInterface;
use App\Repositories\Contracts\EvidenciasCiudadanoRepositoryInterface;
use App\Repositories\Contracts\EvidenciasTramiteRepositoryInterface;
use App\Repositories\Contracts\ResiduoRepositoryInterface;
use App\Repositories\Contracts\RolRepositoryInterface;
use App\Repositories\Contracts\SolicitudRepositoryInterface;
use App\Repositories\Contracts\TramiteRepositoryInterface;
use App\Repositories\Eloquent\CalificacionServicioRepository;
use App\Repositories\Eloquent\CiudadanoRepository;
use App\Repositories\Eloquent\EmpresaRecolectoraRepository;
use App\Repositories\Eloquent\EvidenciasCiudadanoRepository;
use App\Repositories\Eloquent\EvidenciasTramiteRepository;
use App\Repositories\Eloquent\ResiduoRepository;
use App\Repositories\Eloquent\RolRepository;
use App\Repositories\Eloquent\SolicitudRepository;
use App\Repositories\Eloquent\TramiteRepository;
use Dotenv\Dotenv;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

// No lleva uses(TestCase::class): tests/Pest.php ya asocia la carpeta
// tests/Feature con Tests\TestCase, que arranca Laravel en cada prueba.

beforeEach(function () {
    // phpunit.xml obliga a usar SQLite en memoria; aquí se cambia a MySQL
    // leyendo el nombre real de la base de datos del archivo .env.
    $env = Dotenv::parse(file_get_contents(base_path('.env')));

    config([
        'database.default' => 'mysql',
        'database.connections.mysql.database' => $env['DB_DATABASE'],
    ]);
    DB::purge('mysql');

    // Se abre a mano (no con el trait DatabaseTransactions) porque el trait
    // la abriría antes de este beforeEach, sobre SQLite y no sobre MySQL.
    DB::connection('mysql')->beginTransaction();
})->group('mysql');

afterEach(function () {
    // Deshace todo lo que la prueba guardó.
    if (DB::connection('mysql')->transactionLevel() > 0) {
        DB::connection('mysql')->rollBack();
    }
});

// ---------------------------------------------------------------------------
// Datos de prueba (se guardan dentro de la transacción)
// ---------------------------------------------------------------------------

/** Texto corto y único para que los registros de una prueba no choquen con otros. */
function repoUnico(): string
{
    return strtoupper(dechex(random_int(0x100000, 0xFFFFFF)));
}

/** Id del primer tipo de residuo de la base (el script crea Ordinarios y Especiales). */
function repoResiduoId(): int
{
    return (int) Residuo::query()->orderBy('id_tipo_residuo')->value('id_tipo_residuo');
}

/** Guarda un ciudadano activo con rol ciudadano y contraseña '1234'. */
function repoCiudadano(array $cambios = []): Ciudadano
{
    $u = repoUnico();

    return Ciudadano::create(array_merge([
        'id_rol' => config('nopad.rol_ciudadano_id'),
        'nombre_ciudadano' => 'Repo'.$u,
        'apellido_ciudadano' => 'Prueba',
        'email_ciudadano' => 'repo.'.strtolower($u).'@example.test',
        'contrasena_ciudadano' => '1234',
        'estado_ciudadano' => config('nopad.estado_activo'),
    ], $cambios));
}

/** Guarda una solicitud pendiente de hoy, de un ciudadano. */
function repoSolicitud(Ciudadano $ciudadano, array $cambios = []): Solicitud
{
    return Solicitud::create(array_merge([
        'id_ciudadano' => $ciudadano->id_ciudadano,
        'id_residuo' => repoResiduoId(),
        'fecha_reporte' => now()->toDateString(),
        'hora_reporte' => '08:00:00',
        'direccion' => 'Calle Repo '.repoUnico(),
        'prioridad' => 'media',
        'estado_solicitud' => 'pendiente',
    ], $cambios));
}

/** Guarda una empresa recolectora con nombre y NIT únicos. */
function repoEmpresa(?int $tipoResiduo = null, array $cambios = []): EmpresaRecolectora
{
    return EmpresaRecolectora::create(array_merge([
        'id_tipo_residuo' => $tipoResiduo ?? repoResiduoId(),
        'nombre' => 'EmpRepo'.repoUnico(),
        'nit' => '9'.random_int(10000000, 99999999),
    ], $cambios));
}

/** Guarda un trámite creado ahora, con plazo de 10 horas. */
function repoTramite(Solicitud $solicitud, EmpresaRecolectora $empresa, string $estado = 'asignado'): Tramite
{
    return Tramite::create([
        'id_solicitud' => $solicitud->id_solicitud,
        'id_empresas' => $empresa->id_empresas,
        'fecha_creacion' => now(),
        'fecha_limite' => now()->addHours(10),
        'estado_tramite' => $estado,
    ]);
}

/** De una lista de registros, deja solo los ids que creó la prueba, en el orden en que salieron. */
function repoSoloMios(Collection $registros, string $columnaId, array $ids): array
{
    return $registros->pluck($columnaId)
        ->filter(fn ($id) => in_array($id, $ids, true))
        ->values()
        ->all();
}

// ---------------------------------------------------------------------------
// Conexión de las interfaces con sus implementaciones
// ---------------------------------------------------------------------------

test('cada interfaz de repositorio entrega su implementación Eloquent', function (string $interfaz, string $clase) {
    expect(app($interfaz))->toBeInstanceOf($clase);
})->with([
    'Rol' => [RolRepositoryInterface::class, RolRepository::class],
    'Ciudadano' => [CiudadanoRepositoryInterface::class, CiudadanoRepository::class],
    'Residuo' => [ResiduoRepositoryInterface::class, ResiduoRepository::class],
    'EmpresaRecolectora' => [EmpresaRecolectoraRepositoryInterface::class, EmpresaRecolectoraRepository::class],
    'Solicitud' => [SolicitudRepositoryInterface::class, SolicitudRepository::class],
    'Tramite' => [TramiteRepositoryInterface::class, TramiteRepository::class],
    'EvidenciasCiudadano' => [EvidenciasCiudadanoRepositoryInterface::class, EvidenciasCiudadanoRepository::class],
    'CalificacionServicio' => [CalificacionServicioRepositoryInterface::class, CalificacionServicioRepository::class],
    'EvidenciasTramite' => [EvidenciasTramiteRepositoryInterface::class, EvidenciasTramiteRepository::class],
]);

// ---------------------------------------------------------------------------
// RolRepository (y los métodos comunes de BaseRepository)
// ---------------------------------------------------------------------------

describe('RolRepository y BaseRepository', function () {
    test('create guarda el rol y find lo devuelve', function () {
        $repo = app(RolRepositoryInterface::class);
        $nombre = 'rol_repo_'.repoUnico();

        $rol = $repo->create(['nombre_rol' => $nombre, 'descripcion_rol' => 'Rol de prueba', 'estado_rol' => 1]);

        expect($rol->id_rol)->toBeInt()
            ->and($repo->find($rol->id_rol)->nombre_rol)->toBe($nombre);
    });

    test('find devuelve NULL si el rol no existe', function () {
        expect(app(RolRepositoryInterface::class)->find(999999999))->toBeNull();
    });

    test('findOrFail lanza 404 si el rol no existe', function () {
        app(RolRepositoryInterface::class)->findOrFail(999999999);
    })->throws(ModelNotFoundException::class);

    test('update cambia el registro y lo deja guardado', function () {
        $repo = app(RolRepositoryInterface::class);
        $rol = $repo->create(['nombre_rol' => 'rol_repo_'.repoUnico(), 'descripcion_rol' => 'antes', 'estado_rol' => 1]);

        $actualizado = $repo->update($rol->id_rol, ['descripcion_rol' => 'despues']);

        expect($actualizado->descripcion_rol)->toBe('despues')
            ->and(Rol::find($rol->id_rol)->descripcion_rol)->toBe('despues');
    });

    test('update lanza 404 si el rol no existe', function () {
        app(RolRepositoryInterface::class)->update(999999999, ['descripcion_rol' => 'x']);
    })->throws(ModelNotFoundException::class);

    test('delete borra el registro', function () {
        $repo = app(RolRepositoryInterface::class);
        $rol = $repo->create(['nombre_rol' => 'rol_repo_'.repoUnico(), 'estado_rol' => 1]);

        expect($repo->delete($rol->id_rol))->toBeTrue()
            ->and(Rol::find($rol->id_rol))->toBeNull();
    });

    test('delete lanza 404 si el rol no existe', function () {
        app(RolRepositoryInterface::class)->delete(999999999);
    })->throws(ModelNotFoundException::class);

    test('all devuelve los roles, incluido el recién creado', function () {
        $repo = app(RolRepositoryInterface::class);
        $rol = $repo->create(['nombre_rol' => 'rol_repo_'.repoUnico(), 'estado_rol' => 1]);

        $todos = $repo->all();

        expect($todos)->toBeInstanceOf(Collection::class)
            ->and($todos->pluck('id_rol')->all())->toContain($rol->id_rol);
    });

    test('paginate devuelve una página del tamaño pedido', function () {
        $repo = app(RolRepositoryInterface::class);
        $repo->create(['nombre_rol' => 'rol_repo_a'.repoUnico(), 'estado_rol' => 1]);
        $repo->create(['nombre_rol' => 'rol_repo_b'.repoUnico(), 'estado_rol' => 1]);

        $pagina = $repo->paginate(2);

        expect($pagina)->toBeInstanceOf(LengthAwarePaginator::class)
            ->and($pagina->perPage())->toBe(2)
            ->and($pagina->count())->toBeLessThanOrEqual(2)
            ->and($pagina->total())->toBeGreaterThanOrEqual(2);
    });

    test('existeNombre distingue el nombre ocupado, el propio y el libre', function () {
        $repo = app(RolRepositoryInterface::class);
        $nombre = 'rol_repo_'.repoUnico();
        $rol = $repo->create(['nombre_rol' => $nombre, 'estado_rol' => 1]);
        $otro = $repo->create(['nombre_rol' => 'rol_repo_'.repoUnico(), 'estado_rol' => 1]);

        expect($repo->existeNombre($nombre))->toBeTrue()
            ->and($repo->existeNombre("  {$nombre}  "))->toBeTrue()                      // ignora espacios
            ->and($repo->existeNombre($nombre, $rol->id_rol))->toBeFalse()               // su propio nombre
            ->and($repo->existeNombre($nombre, $otro->id_rol))->toBeTrue()               // el de otro rol
            ->and($repo->existeNombre('rol_que_no_existe_'.repoUnico()))->toBeFalse();
    });

    test('porEstado filtra por estado y ordena por nombre', function () {
        $repo = app(RolRepositoryInterface::class);
        $u = repoUnico();
        $b = $repo->create(['nombre_rol' => "rol_b_{$u}", 'estado_rol' => 0]);
        $a = $repo->create(['nombre_rol' => "rol_a_{$u}", 'estado_rol' => 0]);
        $activo = $repo->create(['nombre_rol' => "rol_c_{$u}", 'estado_rol' => 1]);

        $inactivos = $repo->porEstado(0);

        expect(repoSoloMios($inactivos, 'id_rol', [$a->id_rol, $b->id_rol]))->toBe([$a->id_rol, $b->id_rol])
            ->and($inactivos->pluck('id_rol')->all())->not->toContain($activo->id_rol);
    });
});

// ---------------------------------------------------------------------------
// ResiduoRepository
// ---------------------------------------------------------------------------

describe('ResiduoRepository', function () {
    test('findByNombre encuentra los dos tipos de residuo del script', function (string $clave) {
        $nombre = config("nopad.residuo.{$clave}");

        $residuo = app(ResiduoRepositoryInterface::class)->findByNombre($nombre);

        expect($residuo)->toBeInstanceOf(Residuo::class)
            ->and($residuo->nombre_tipo_residuo)->toBe($nombre);
    })->with(['ordinarios', 'especiales']);

    test('findByNombre ignora los espacios alrededor del nombre', function () {
        $nombre = config('nopad.residuo.ordinarios');

        expect(app(ResiduoRepositoryInterface::class)->findByNombre("  {$nombre}  "))->not->toBeNull();
    });

    test('findByNombre devuelve NULL si el nombre no existe', function () {
        expect(app(ResiduoRepositoryInterface::class)->findByNombre('Peligrosos'))->toBeNull();
    });
});

// ---------------------------------------------------------------------------
// EmpresaRecolectoraRepository
// ---------------------------------------------------------------------------

describe('EmpresaRecolectoraRepository', function () {
    test('findByNombre ignora espacios y trae el tipo de residuo', function () {
        $empresa = repoEmpresa();

        $encontrada = app(EmpresaRecolectoraRepositoryInterface::class)->findByNombre("  {$empresa->nombre}  ");

        expect($encontrada->id_empresas)->toBe($empresa->id_empresas)
            ->and($encontrada->relationLoaded('residuo'))->toBeTrue()
            ->and($encontrada->residuo)->toBeInstanceOf(Residuo::class);
    });

    test('findByNombre devuelve NULL si el nombre no existe', function () {
        expect(app(EmpresaRecolectoraRepositoryInterface::class)->findByNombre('Empresa que no existe'))->toBeNull();
    });

    test('existeNit distingue el NIT ocupado, el propio y el libre', function () {
        $repo = app(EmpresaRecolectoraRepositoryInterface::class);
        $empresa = repoEmpresa();
        $otra = repoEmpresa();

        expect($repo->existeNit($empresa->nit))->toBeTrue()
            ->and($repo->existeNit("  {$empresa->nit}  "))->toBeTrue()
            ->and($repo->existeNit($empresa->nit, $empresa->id_empresas))->toBeFalse()
            ->and($repo->existeNit($empresa->nit, $otra->id_empresas))->toBeTrue()
            ->and($repo->existeNit('000-sin-nit'))->toBeFalse();
    });

    test('existeNombre distingue el nombre ocupado, el propio y el libre', function () {
        $repo = app(EmpresaRecolectoraRepositoryInterface::class);
        $empresa = repoEmpresa();
        $otra = repoEmpresa();

        expect($repo->existeNombre($empresa->nombre))->toBeTrue()
            ->and($repo->existeNombre($empresa->nombre, $empresa->id_empresas))->toBeFalse()
            ->and($repo->existeNombre($empresa->nombre, $otra->id_empresas))->toBeTrue()
            ->and($repo->existeNombre('Empresa que no existe'))->toBeFalse();
    });

    test('porTipoResiduo trae las empresas de ese tipo ordenadas por nombre', function () {
        $u = repoUnico();
        $zeta = repoEmpresa(null, ['nombre' => "Zeta{$u}"]);
        $alfa = repoEmpresa(null, ['nombre' => "Alfa{$u}"]);

        $lista = app(EmpresaRecolectoraRepositoryInterface::class)->porTipoResiduo(repoResiduoId());

        expect(repoSoloMios($lista, 'id_empresas', [$alfa->id_empresas, $zeta->id_empresas]))
            ->toBe([$alfa->id_empresas, $zeta->id_empresas])
            ->and($lista->first()->relationLoaded('residuo'))->toBeTrue();
    });

    test('porTipoResiduo no trae las empresas de otro tipo', function () {
        $tipos = Residuo::query()->orderBy('id_tipo_residuo')->pluck('id_tipo_residuo')->all();
        expect(count($tipos))->toBeGreaterThan(1);

        $deOtroTipo = repoEmpresa($tipos[1]);

        $lista = app(EmpresaRecolectoraRepositoryInterface::class)->porTipoResiduo($tipos[0]);

        expect($lista->pluck('id_empresas')->all())->not->toContain($deOtroTipo->id_empresas);
    });
});

// ---------------------------------------------------------------------------
// CiudadanoRepository
// ---------------------------------------------------------------------------

describe('CiudadanoRepository', function () {
    test('findByEmail ignora mayúsculas y espacios y trae el rol', function () {
        $ciudadano = repoCiudadano();
        $escrito = '  '.strtoupper($ciudadano->email_ciudadano).'  ';

        $encontrado = app(CiudadanoRepositoryInterface::class)->findByEmail($escrito);

        expect($encontrado->id_ciudadano)->toBe($ciudadano->id_ciudadano)
            ->and($encontrado->relationLoaded('rol'))->toBeTrue()
            ->and($encontrado->rol)->toBeInstanceOf(Rol::class);
    });

    test('findByEmail devuelve NULL si el email no existe', function () {
        expect(app(CiudadanoRepositoryInterface::class)->findByEmail('nadie@example.test'))->toBeNull();
    });

    test('findByCredenciales devuelve al ciudadano si la contraseña es correcta', function () {
        $ciudadano = repoCiudadano();

        $encontrado = app(CiudadanoRepositoryInterface::class)
            ->findByCredenciales($ciudadano->email_ciudadano, '1234');

        expect($encontrado?->id_ciudadano)->toBe($ciudadano->id_ciudadano);
    });

    test('findByCredenciales devuelve NULL con contraseña incorrecta', function () {
        $ciudadano = repoCiudadano();

        expect(app(CiudadanoRepositoryInterface::class)->findByCredenciales($ciudadano->email_ciudadano, 'mala'))
            ->toBeNull();
    });

    test('findByCredenciales devuelve NULL si el email no existe', function () {
        expect(app(CiudadanoRepositoryInterface::class)->findByCredenciales('nadie@example.test', '1234'))
            ->toBeNull();
    });

    test('existeEmail distingue el email ocupado, el propio y el libre', function () {
        $repo = app(CiudadanoRepositoryInterface::class);
        $ciudadano = repoCiudadano();
        $otro = repoCiudadano();
        $email = $ciudadano->email_ciudadano;

        expect($repo->existeEmail($email))->toBeTrue()
            ->and($repo->existeEmail(' '.strtoupper($email).' '))->toBeTrue()
            ->and($repo->existeEmail($email, $ciudadano->id_ciudadano))->toBeFalse()
            ->and($repo->existeEmail($email, $otro->id_ciudadano))->toBeTrue()
            ->and($repo->existeEmail('libre@example.test'))->toBeFalse();
    });

    test('porEstado filtra por estado y ordena por apellido y nombre', function () {
        $u = repoUnico();
        $segundo = repoCiudadano(['apellido_ciudadano' => "Bb{$u}", 'estado_ciudadano' => 0]);
        $primero = repoCiudadano(['apellido_ciudadano' => "Aa{$u}", 'estado_ciudadano' => 0]);
        $activo = repoCiudadano(['apellido_ciudadano' => "Cc{$u}", 'estado_ciudadano' => 1]);

        $inactivos = app(CiudadanoRepositoryInterface::class)->porEstado(0);

        expect(repoSoloMios($inactivos, 'id_ciudadano', [$primero->id_ciudadano, $segundo->id_ciudadano]))
            ->toBe([$primero->id_ciudadano, $segundo->id_ciudadano])
            ->and($inactivos->pluck('id_ciudadano')->all())->not->toContain($activo->id_ciudadano)
            ->and($inactivos->first()->relationLoaded('rol'))->toBeTrue();
    });

    test('buscar encuentra por nombre, apellido, email o teléfono', function (string $campo) {
        $u = repoUnico();
        $ciudadano = repoCiudadano([
            'nombre_ciudadano' => "Nom{$u}",
            'apellido_ciudadano' => "Ape{$u}",
            'telefono_ciudadano' => '31'.random_int(10000000, 99999999),
        ]);

        $termino = match ($campo) {
            'nombre' => "Nom{$u}",
            'apellido' => "Ape{$u}",
            'email' => $ciudadano->email_ciudadano,
            'telefono' => $ciudadano->telefono_ciudadano,
        };

        $pagina = app(CiudadanoRepositoryInterface::class)->buscar($termino);

        expect($pagina)->toBeInstanceOf(LengthAwarePaginator::class)
            ->and($pagina->total())->toBe(1)
            ->and($pagina->items()[0]->id_ciudadano)->toBe($ciudadano->id_ciudadano)
            ->and($pagina->items()[0]->relationLoaded('rol'))->toBeTrue();
    })->with(['nombre', 'apellido', 'email', 'telefono']);

    test('buscar trata % y _ como texto normal, no como comodines', function () {
        $u = repoUnico();
        $conSimbolo = repoCiudadano(['nombre_ciudadano' => "Zz%{$u}"]);
        $sinSimbolo = repoCiudadano(['nombre_ciudadano' => "ZzX{$u}"]);

        $ids = collect(app(CiudadanoRepositoryInterface::class)->buscar("Zz%{$u}")->items())
            ->pluck('id_ciudadano')->all();

        expect($ids)->toContain($conSimbolo->id_ciudadano)
            ->and($ids)->not->toContain($sinSimbolo->id_ciudadano);
    });

    test('buscar sin término devuelve a todos, paginados', function () {
        repoCiudadano();
        repoCiudadano();

        $pagina = app(CiudadanoRepositoryInterface::class)->buscar(null, 2);

        expect($pagina->perPage())->toBe(2)
            ->and($pagina->count())->toBeLessThanOrEqual(2)
            ->and($pagina->total())->toBeGreaterThanOrEqual(2);
    });

    test('cambiarEstado actualiza el estado y lo deja guardado', function () {
        $ciudadano = repoCiudadano();

        $actualizado = app(CiudadanoRepositoryInterface::class)->cambiarEstado($ciudadano->id_ciudadano, 0);

        expect($actualizado->estado_ciudadano)->toBe(0)
            ->and(Ciudadano::find($ciudadano->id_ciudadano)->estado_ciudadano)->toBe(0);
    });
});

// ---------------------------------------------------------------------------
// SolicitudRepository
// ---------------------------------------------------------------------------

describe('SolicitudRepository', function () {
    test('porCiudadano trae solo las solicitudes de ese ciudadano, la más reciente primero', function () {
        $ciudadano = repoCiudadano();
        $otro = repoCiudadano();
        $temprano = repoSolicitud($ciudadano, ['hora_reporte' => '08:00:00']);
        $tarde = repoSolicitud($ciudadano, ['hora_reporte' => '09:00:00']);
        $ajena = repoSolicitud($otro);

        $lista = app(SolicitudRepositoryInterface::class)->porCiudadano($ciudadano->id_ciudadano);

        expect($lista->pluck('id_solicitud')->all())->toBe([$tarde->id_solicitud, $temprano->id_solicitud])
            ->and($lista->pluck('id_solicitud')->all())->not->toContain($ajena->id_solicitud)
            ->and($lista->first()->relationLoaded('residuo'))->toBeTrue();
    });

    test('porEstado filtra por estado, la más antigua primero, con ciudadano y residuo', function () {
        $ciudadano = repoCiudadano();
        $tarde = repoSolicitud($ciudadano, ['hora_reporte' => '09:00:00']);
        $temprano = repoSolicitud($ciudadano, ['hora_reporte' => '08:00:00']);

        $pendientes = app(SolicitudRepositoryInterface::class)->porEstado('pendiente');

        expect(repoSoloMios($pendientes, 'id_solicitud', [$temprano->id_solicitud, $tarde->id_solicitud]))
            ->toBe([$temprano->id_solicitud, $tarde->id_solicitud])
            ->and($pendientes->first()->relationLoaded('ciudadano'))->toBeTrue()
            ->and($pendientes->first()->relationLoaded('residuo'))->toBeTrue();
    });

    test('cambiarEstado actualiza el estado y lo deja guardado', function () {
        $solicitud = repoSolicitud(repoCiudadano());

        $actualizada = app(SolicitudRepositoryInterface::class)->cambiarEstado($solicitud->id_solicitud, 'cancelada');

        expect($actualizada->estado_solicitud)->toBe('cancelada')
            ->and(Solicitud::find($solicitud->id_solicitud)->estado_solicitud)->toBe('cancelada');
    });

    test('findDetalle trae ciudadano, residuo, trámites con su empresa, evidencias y calificación', function () {
        $ciudadano = repoCiudadano();
        $solicitud = repoSolicitud($ciudadano);
        $empresa = repoEmpresa();
        $tramite = repoTramite($solicitud, $empresa);

        $detalle = app(SolicitudRepositoryInterface::class)->findDetalle($solicitud->id_solicitud);

        expect($detalle->ciudadano->id_ciudadano)->toBe($ciudadano->id_ciudadano)
            ->and($detalle->residuo)->toBeInstanceOf(Residuo::class)
            ->and($detalle->tramites)->toHaveCount(1)
            ->and($detalle->tramites->first()->id_tramite)->toBe($tramite->id_tramite)
            ->and($detalle->tramites->first()->empresa->id_empresas)->toBe($empresa->id_empresas)
            ->and($detalle->relationLoaded('evidencias'))->toBeTrue()
            ->and($detalle->relationLoaded('calificacion'))->toBeTrue()
            ->and($detalle->calificacion)->toBeNull();
    });

    test('findDetalle devuelve NULL si la solicitud no existe', function () {
        expect(app(SolicitudRepositoryInterface::class)->findDetalle(999999999))->toBeNull();
    });
});

// ---------------------------------------------------------------------------
// TramiteRepository
// ---------------------------------------------------------------------------

describe('TramiteRepository', function () {
    test('porSolicitud trae los trámites de la solicitud con su empresa', function () {
        $solicitud = repoSolicitud(repoCiudadano());
        $empresa = repoEmpresa();
        $tramite = repoTramite($solicitud, $empresa);

        $lista = app(TramiteRepositoryInterface::class)->porSolicitud($solicitud->id_solicitud);

        expect($lista)->toHaveCount(1)
            ->and($lista->first()->id_tramite)->toBe($tramite->id_tramite)
            ->and($lista->first()->relationLoaded('empresa'))->toBeTrue();
    });

    test('findPorSolicitudEnEstados encuentra el trámite solo si está en uno de los estados', function () {
        $solicitud = repoSolicitud(repoCiudadano());
        $tramite = repoTramite($solicitud, repoEmpresa(), 'asignado');
        $repo = app(TramiteRepositoryInterface::class);

        $vigente = $repo->findPorSolicitudEnEstados($solicitud->id_solicitud, ['asignado', 'en_ejecucion']);
        $finalizado = $repo->findPorSolicitudEnEstados($solicitud->id_solicitud, ['finalizado']);

        expect($vigente->id_tramite)->toBe($tramite->id_tramite)
            ->and($vigente->relationLoaded('empresa'))->toBeTrue()
            ->and($finalizado)->toBeNull();
    });

    test('porEmpresa trae los trámites de la empresa con su solicitud', function () {
        $empresa = repoEmpresa();
        $solicitud = repoSolicitud(repoCiudadano());
        $tramite = repoTramite($solicitud, $empresa);
        repoTramite(repoSolicitud(repoCiudadano()), repoEmpresa());   // de otra empresa

        $lista = app(TramiteRepositoryInterface::class)->porEmpresa($empresa->id_empresas);

        expect($lista)->toHaveCount(1)
            ->and($lista->first()->id_tramite)->toBe($tramite->id_tramite)
            ->and($lista->first()->relationLoaded('solicitud'))->toBeTrue();
    });

    test('cambiarEstado actualiza el estado y lo deja guardado', function () {
        $tramite = repoTramite(repoSolicitud(repoCiudadano()), repoEmpresa());

        $actualizado = app(TramiteRepositoryInterface::class)->cambiarEstado($tramite->id_tramite, 'en_ejecucion');

        expect($actualizado->estado_tramite)->toBe('en_ejecucion')
            ->and(Tramite::find($tramite->id_tramite)->estado_tramite)->toBe('en_ejecucion');
    });
});

// ---------------------------------------------------------------------------
// EvidenciasCiudadanoRepository
// ---------------------------------------------------------------------------

describe('EvidenciasCiudadanoRepository', function () {
    test('porSolicitud trae solo las evidencias de la solicitud, por fecha', function () {
        $repo = app(EvidenciasCiudadanoRepositoryInterface::class);
        $solicitud = repoSolicitud(repoCiudadano());
        $otra = repoSolicitud(repoCiudadano());

        $manana = $repo->create([
            'id_solicitud' => $solicitud->id_solicitud,
            'tipo_archivo' => 'imagen',
            'fecha_evidencia' => now()->addDay()->toDateString(),
            'ruta_archivo' => 'evidencias/ciudadano/repo_manana.jpg',
        ]);
        $hoy = $repo->create([
            'id_solicitud' => $solicitud->id_solicitud,
            'tipo_archivo' => 'imagen',
            'fecha_evidencia' => now()->toDateString(),
            'ruta_archivo' => 'evidencias/ciudadano/repo_hoy.jpg',
        ]);
        $ajena = $repo->create([
            'id_solicitud' => $otra->id_solicitud,
            'tipo_archivo' => 'imagen',
            'fecha_evidencia' => now()->toDateString(),
            'ruta_archivo' => 'evidencias/ciudadano/repo_ajena.jpg',
        ]);

        $lista = $repo->porSolicitud($solicitud->id_solicitud);

        expect($lista->pluck('id_evidencias')->all())->toBe([$hoy->id_evidencias, $manana->id_evidencias])
            ->and($lista->pluck('id_evidencias')->all())->not->toContain($ajena->id_evidencias);
    });

    test('porSolicitud devuelve una lista vacía si no hay evidencias', function () {
        $solicitud = repoSolicitud(repoCiudadano());

        expect(app(EvidenciasCiudadanoRepositoryInterface::class)->porSolicitud($solicitud->id_solicitud))->toBeEmpty();
    });
});

// ---------------------------------------------------------------------------
// EvidenciasTramiteRepository
// ---------------------------------------------------------------------------

describe('EvidenciasTramiteRepository', function () {
    test('porTramite trae solo las evidencias del trámite, por fecha', function () {
        $repo = app(EvidenciasTramiteRepositoryInterface::class);
        $tramite = repoTramite(repoSolicitud(repoCiudadano()), repoEmpresa());
        $otro = repoTramite(repoSolicitud(repoCiudadano()), repoEmpresa());

        $manana = $repo->create([
            'id_tramite' => $tramite->id_tramite,
            'tipo_archivo' => 'imagen',
            'ruta_archivo' => 'evidencias/tramite/repo_manana.jpg',
            'fecha_evidencia' => now()->addDay()->toDateString(),
            'descripcion' => 'Manana',
        ]);
        $hoy = $repo->create([
            'id_tramite' => $tramite->id_tramite,
            'tipo_archivo' => 'imagen',
            'ruta_archivo' => 'evidencias/tramite/repo_hoy.jpg',
            'fecha_evidencia' => now()->toDateString(),
            'descripcion' => 'Hoy',
        ]);
        $ajena = $repo->create([
            'id_tramite' => $otro->id_tramite,
            'tipo_archivo' => 'imagen',
            'ruta_archivo' => 'evidencias/tramite/repo_ajena.jpg',
            'fecha_evidencia' => now()->toDateString(),
        ]);

        $lista = $repo->porTramite($tramite->id_tramite);

        expect($lista->pluck('id_evidencia_tramite')->all())
            ->toBe([$hoy->id_evidencia_tramite, $manana->id_evidencia_tramite])
            ->and($lista->pluck('id_evidencia_tramite')->all())->not->toContain($ajena->id_evidencia_tramite);
    });

    test('porTramite devuelve una lista vacía si no hay evidencias', function () {
        $tramite = repoTramite(repoSolicitud(repoCiudadano()), repoEmpresa());

        expect(app(EvidenciasTramiteRepositoryInterface::class)->porTramite($tramite->id_tramite))->toBeEmpty();
    });
});

// ---------------------------------------------------------------------------
// CalificacionServicioRepository
// ---------------------------------------------------------------------------

describe('CalificacionServicioRepository', function () {
    test('una solicitud nueva no tiene calificación', function () {
        $solicitud = repoSolicitud(repoCiudadano());
        $repo = app(CalificacionServicioRepositoryInterface::class);

        expect($repo->findBySolicitud($solicitud->id_solicitud))->toBeNull()
            ->and($repo->existeParaSolicitud($solicitud->id_solicitud))->toBeFalse();
    });

    test('una solicitud que no existe no tiene calificación', function () {
        $repo = app(CalificacionServicioRepositoryInterface::class);

        expect($repo->findBySolicitud(999999999))->toBeNull()
            ->and($repo->existeParaSolicitud(999999999))->toBeFalse();
    });

    test('encuentra la calificación de una solicitud ya calificada', function () {
        // Usa una calificación que ya exista en la base (la de los datos de ejemplo).
        $existente = CalificacionServicio::query()->first();

        if ($existente === null) {
            $this->markTestSkipped('No hay ninguna calificación en la base de datos para consultar.');
        }

        $repo = app(CalificacionServicioRepositoryInterface::class);

        expect($repo->findBySolicitud($existente->id_solicitud)->id_calificacion)->toBe($existente->id_calificacion)
            ->and($repo->existeParaSolicitud($existente->id_solicitud))->toBeTrue();
    });
});
