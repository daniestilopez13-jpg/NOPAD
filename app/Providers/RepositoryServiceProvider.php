<?php

namespace App\Providers;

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
use Illuminate\Support\ServiceProvider;

/**
 * Une cada interfaz de repositorio con su implementación.
 * Al pedir la interfaz (inyección en services), Laravel entrega
 * la implementación Eloquent.
 */
class RepositoryServiceProvider extends ServiceProvider
{
    /**
     * Interfaz => implementación. Laravel lee esta propiedad y registra cada par.
     *
     * @var array<class-string, class-string>
     */
    public array $bindings = [
        RolRepositoryInterface::class => RolRepository::class,
        CiudadanoRepositoryInterface::class => CiudadanoRepository::class,
        ResiduoRepositoryInterface::class => ResiduoRepository::class,
        EmpresaRecolectoraRepositoryInterface::class => EmpresaRecolectoraRepository::class,
        SolicitudRepositoryInterface::class => SolicitudRepository::class,
        TramiteRepositoryInterface::class => TramiteRepository::class,
        EvidenciasCiudadanoRepositoryInterface::class => EvidenciasCiudadanoRepository::class,
        CalificacionServicioRepositoryInterface::class => CalificacionServicioRepository::class,
        EvidenciasTramiteRepositoryInterface::class => EvidenciasTramiteRepository::class,
    ];
}
