<?php

/*
|--------------------------------------------------------------------------
| Pruebas del EmpresaRecolectoraService
|--------------------------------------------------------------------------
|
| No usan MySQL: los repositorios se reemplazan por mocks.
|
|   php artisan test --filter=EmpresaRecolectoraService
|
*/

use App\Models\EmpresaRecolectora;
use App\Models\Residuo;
use App\Repositories\Contracts\EmpresaRecolectoraRepositoryInterface;
use App\Repositories\Contracts\ResiduoRepositoryInterface;
use App\Services\EmpresaRecolectoraService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;
use Mockery\MockInterface;

// Arranca Laravel en cada prueba (config(), DB, modelos...).


beforeEach(function () {
    config([
        'nopad.residuo.ordinarios' => 'Ordinarios',
        'nopad.residuo.especiales' => 'Especiales',
    ]);
});

/** Repositorio de empresas simulado. Por defecto: ni el nombre ni el NIT están repetidos. */
function mockEmpresas(): EmpresaRecolectoraRepositoryInterface&MockInterface
{
    $empresas = Mockery::mock(EmpresaRecolectoraRepositoryInterface::class);
    $empresas->shouldReceive('existeNombre')->andReturnFalse()->byDefault();
    $empresas->shouldReceive('existeNit')->andReturnFalse()->byDefault();

    return $empresas;
}

/** Repositorio de residuos simulado. Por defecto: 1 = Ordinarios y 2 = Especiales. */
function mockResiduosEmpresa(): ResiduoRepositoryInterface&MockInterface
{
    $residuos = Mockery::mock(ResiduoRepositoryInterface::class);
    $residuos->shouldReceive('find')->with(1)
        ->andReturn(new Residuo(['nombre_tipo_residuo' => 'Ordinarios']))->byDefault();
    $residuos->shouldReceive('find')->with(2)
        ->andReturn(new Residuo(['nombre_tipo_residuo' => 'Especiales']))->byDefault();

    return $residuos;
}

/** Servicio real con repositorios simulados; si no se pasa alguno, se usa uno por defecto. */
function servicioEmpresas(
    ?EmpresaRecolectoraRepositoryInterface $empresas = null,
    ?ResiduoRepositoryInterface $residuos = null,
): EmpresaRecolectoraService {
    return new EmpresaRecolectoraService($empresas ?? mockEmpresas(), $residuos ?? mockResiduosEmpresa());
}

/** Datos de una empresa de prueba: con espacios, correo en mayúsculas y teléfono vacío. */
function datosEmpresa(array $cambios = []): array
{
    return array_merge([
        'id_tipo_residuo' => 1,
        'nombre' => ' EcoRecolectores ',
        'telefono' => '',
        'correo' => ' Contacto@Eco.TEST ',
        'nit' => ' 900123456-7 ',
    ], $cambios);
}

/** Ejecuta la acción y devuelve los errores de validación (vacío si no hubo ninguno). */
function erroresEmpresa(Closure $accion): array
{
    try {
        $accion();
    } catch (ValidationException $e) {
        return $e->errors();
    }

    return [];
}

test('registra una empresa limpia', function () {
    $empresas = mockEmpresas();
    $empresas->shouldReceive('create')->once()
        ->withArgs(fn (array $d) => $d['nombre'] === 'EcoRecolectores'           // sin espacios
            && $d['nit'] === '900123456-7'                                        // sin espacios
            && $d['correo'] === 'contacto@eco.test'                               // en minúsculas
            && $d['telefono'] === null                                            // '' -> null
            && $d['id_tipo_residuo'] === 1)
        ->andReturn(new EmpresaRecolectora);

    expect(servicioEmpresas($empresas)->registrar(datosEmpresa()))->toBeInstanceOf(EmpresaRecolectora::class);
});

test('consulta el nombre y el NIT ya limpios para saber si están repetidos', function () {
    $empresas = mockEmpresas();
    $empresas->shouldReceive('existeNombre')->with('EcoRecolectores')->once()->andReturnFalse();
    $empresas->shouldReceive('existeNit')->with('900123456-7')->once()->andReturnFalse();
    $empresas->shouldReceive('create')->once()->andReturn(new EmpresaRecolectora);

    servicioEmpresas($empresas)->registrar(datosEmpresa());
});

test('no registra un nombre repetido', function () {
    $empresas = mockEmpresas();
    $empresas->shouldReceive('existeNombre')->with('EcoRecolectores')->andReturnTrue();
    $empresas->shouldNotReceive('create');

    $errores = erroresEmpresa(fn () => servicioEmpresas($empresas)->registrar(datosEmpresa()));

    expect($errores)->toBe(['nombre' => ['Ya existe una empresa con este nombre.']]);
});

test('no registra un NIT repetido', function () {
    $empresas = mockEmpresas();
    $empresas->shouldReceive('existeNit')->with('900123456-7')->andReturnTrue();
    $empresas->shouldNotReceive('create');

    $errores = erroresEmpresa(fn () => servicioEmpresas($empresas)->registrar(datosEmpresa()));

    expect($errores)->toBe(['nit' => ['Ya existe una empresa con este NIT.']]);
});

test('rechaza un tipo de residuo que no existe', function () {
    $residuos = mockResiduosEmpresa();
    $residuos->shouldReceive('find')->with(9)->andReturnNull();

    $empresas = mockEmpresas();
    $empresas->shouldNotReceive('create');

    $errores = erroresEmpresa(
        fn () => servicioEmpresas($empresas, $residuos)->registrar(datosEmpresa(['id_tipo_residuo' => 9]))
    );

    expect($errores)->toBe(['id_tipo_residuo' => ['El tipo de residuo seleccionado no es válido.']]);
});

test('rechaza un tipo de residuo que no sea Ordinarios ni Especiales', function () {
    $residuos = mockResiduosEmpresa();
    $residuos->shouldReceive('find')->with(3)->andReturn(new Residuo(['nombre_tipo_residuo' => 'Peligrosos']));

    $empresas = mockEmpresas();
    $empresas->shouldNotReceive('create');

    $errores = erroresEmpresa(
        fn () => servicioEmpresas($empresas, $residuos)->registrar(datosEmpresa(['id_tipo_residuo' => 3]))
    );

    expect($errores)->toBe(['id_tipo_residuo' => ['El tipo de residuo seleccionado no es válido.']]);
});

test('exige elegir un tipo de residuo', function () {
    $empresas = mockEmpresas();
    $empresas->shouldNotReceive('create');

    $datos = datosEmpresa();
    unset($datos['id_tipo_residuo']);

    $errores = erroresEmpresa(fn () => servicioEmpresas($empresas)->registrar($datos));

    expect($errores)->toBe(['id_tipo_residuo' => ['Debes elegir un tipo de residuo.']]);
});

test('junta todos los errores en una sola excepción', function () {
    $empresas = mockEmpresas();
    $empresas->shouldReceive('existeNombre')->andReturnTrue();
    $empresas->shouldReceive('existeNit')->andReturnTrue();
    $empresas->shouldNotReceive('create');

    $residuos = mockResiduosEmpresa();
    $residuos->shouldReceive('find')->with(9)->andReturnNull();

    $errores = erroresEmpresa(
        fn () => servicioEmpresas($empresas, $residuos)->registrar(datosEmpresa(['id_tipo_residuo' => 9]))
    );

    expect($errores)->toHaveKeys(['nombre', 'nit', 'id_tipo_residuo']);
});

test('al actualizar solo cambia el teléfono y el correo', function () {
    $empresas = mockEmpresas();
    $empresas->shouldReceive('update')->once()
        ->withArgs(fn (int $id, array $d) => $id === 3
            && $d == ['telefono' => '6012345678', 'correo' => 'nuevo@eco.test'])  // nombre, nit y tipo se ignoran
        ->andReturn(new EmpresaRecolectora);

    servicioEmpresas($empresas)->actualizar(3, [
        'nombre' => 'Otro Nombre',
        'nit' => '999999999-9',
        'id_tipo_residuo' => 2,
        'telefono' => ' 6012345678 ',
        'correo' => ' Nuevo@Eco.TEST ',
    ]);
});

test('al actualizar, un teléfono vacío se guarda como NULL', function () {
    $empresas = mockEmpresas();
    $empresas->shouldReceive('update')->once()
        ->withArgs(fn (int $id, array $d) => $id === 3 && $d == ['telefono' => null])
        ->andReturn(new EmpresaRecolectora);

    servicioEmpresas($empresas)->actualizar(3, ['telefono' => '   ', 'nit' => '1']);
});

test('al actualizar no revisa nombre ni NIT repetidos', function () {
    $empresas = mockEmpresas();
    $empresas->shouldNotReceive('existeNombre');
    $empresas->shouldNotReceive('existeNit');
    $empresas->shouldReceive('update')->once()->andReturn(new EmpresaRecolectora);

    servicioEmpresas($empresas)->actualizar(3, ['nombre' => 'Repetido', 'telefono' => '3001234567']);
});

test('listar entrega las empresas con su tipo de residuo', function () {
    $lista = new Collection([new EmpresaRecolectora]);
    $empresas = mockEmpresas();
    $empresas->shouldReceive('all')->with(['residuo'])->once()->andReturn($lista);

    expect(servicioEmpresas($empresas)->listar())->toBe($lista);
});

test('obtener carga el tipo de residuo de la empresa', function () {
    $empresa = new EmpresaRecolectora;
    $empresas = mockEmpresas();
    $empresas->shouldReceive('find')->with(3, ['residuo'])->once()->andReturn($empresa);

    expect(servicioEmpresas($empresas)->obtener(3))->toBe($empresa);
});

test('obtener lanza 404 si la empresa no existe', function () {
    $empresas = mockEmpresas();
    $empresas->shouldReceive('find')->andReturnNull();

    servicioEmpresas($empresas)->obtener(99);
})->throws(ModelNotFoundException::class);

test('disponiblesPorTipo entrega las empresas de ese tipo de residuo', function () {
    $lista = new Collection([new EmpresaRecolectora]);
    $empresas = mockEmpresas();
    $empresas->shouldReceive('porTipoResiduo')->with(2)->once()->andReturn($lista);

    expect(servicioEmpresas($empresas)->disponiblesPorTipo(2))->toBe($lista);
});
