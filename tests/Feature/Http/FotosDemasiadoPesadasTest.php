<?php

/*
|--------------------------------------------------------------------------
| Pruebas del respaldo cuando las fotos superan post_max_size
|--------------------------------------------------------------------------
|
| Si la petición supera post_max_size, PHP descarta todo el cuerpo y el
| middleware ValidatePostSize lanza PostTooLargeException. bootstrap/app.php
| vuelve al formulario con ?fotos=pesadas y la vista muestra el aviso.
|
| Aquí se simula enviando una cabecera Content-Length mayor que post_max_size.
|
|   php artisan test --filter=FotosDemasiadoPesadas
|
*/

use App\Models\Residuo;
use App\Services\ResiduoService;
use App\Services\SolicitudService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Testing\TestResponse;
use Mockery\MockInterface;

/** POST con un Content-Length de 30 MB (mayor que post_max_size = 25M) y el Referer indicado. */
function postDemasiadoPesado(string $url, ?string $referer): TestResponse
{
    $servidor = ['CONTENT_LENGTH' => 30 * 1024 * 1024];

    if ($referer !== null) {
        $servidor['HTTP_REFERER'] = $referer;
    }

    return test()->call('POST', $url, server: $servidor);
}

test('vuelve al formulario de crear con ?fotos=pesadas sin pasar por la página de error', function () {
    $this->mock(SolicitudService::class, fn (MockInterface $mock) => $mock->shouldNotReceive('registrar'));

    postDemasiadoPesado(route('solicitudes.store'), route('solicitudes.create'))
        ->assertRedirect(route('solicitudes.create').'?fotos=pesadas');
});

test('desde el detalle vuelve al detalle, sin repetir parámetros anteriores', function () {
    postDemasiadoPesado(route('solicitudes.evidencias.store', 5), route('solicitudes.show', 5).'?fotos=pesadas#fotos')
        ->assertRedirect(route('solicitudes.show', 5).'?fotos=pesadas');
});

test('si el Referer es de otro sitio o falta, vuelve al inicio', function (?string $referer) {
    postDemasiadoPesado(route('solicitudes.store'), $referer)
        ->assertRedirect(url('/').'?fotos=pesadas');
})->with([
    'otro sitio' => 'https://sitio-ajeno.example/formulario',
    'sin Referer' => null,
]);

test('una petición JSON demasiado grande sigue recibiendo JSON 413', function () {
    $this->call('POST', route('solicitudes.store'), server: [
        'CONTENT_LENGTH' => 30 * 1024 * 1024,
        'HTTP_ACCEPT' => 'application/json',
    ])->assertStatus(413);
});

test('el formulario muestra el aviso cuando llega ?fotos=pesadas', function () {
    $this->mock(ResiduoService::class, fn (MockInterface $mock) => $mock->shouldReceive('listar')->andReturn(new Collection([
        (new Residuo)->forceFill(['id_tipo_residuo' => 1, 'nombre_tipo_residuo' => 'Ordinarios']),
    ])));

    $this->actingAs(ciudadanoConRol(), 'ciudadano')
        ->get(route('solicitudes.create', ['fotos' => 'pesadas']))
        ->assertOk()
        ->assertSee('Las fotos pesan demasiado. Máximo 3 fotos y 20 MB en total.')
        ->assertSee('No se guardó nada: vuelve a escribir los datos y a elegir las fotos.');
});

test('sin ?fotos=pesadas no aparece el aviso', function () {
    $this->mock(ResiduoService::class, fn (MockInterface $mock) => $mock->shouldReceive('listar')->andReturn(new Collection));

    $this->actingAs(ciudadanoConRol(), 'ciudadano')
        ->get(route('solicitudes.create'))
        ->assertOk()
        ->assertDontSee('No se guardó nada');
});
