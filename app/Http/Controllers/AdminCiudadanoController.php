<?php

namespace App\Http\Controllers;

use App\Http\Requests\CrearPersonalRequest;
use App\Http\Requests\FiltroCiudadanosRequest;
use App\Services\CiudadanoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Cuentas que gestiona el administrador (rutas con rol:administrador): listar
 * todas las cuentas con su rol, crear gestores u operativos, activar e
 * inactivar.
 *
 * El id del administrador sale siempre de la sesión. Las reglas (solo gestor
 * u operativo, email no repetido, no inactivar la propia cuenta) las revisa
 * CiudadanoService; sus excepciones se convierten solas en 404 o en errores
 * en la pantalla.
 */
class AdminCiudadanoController extends Controller
{
    /**
     * Cuentas por página en el listado.
     */
    private const POR_PAGINA = 15;

    public function __construct(
        private CiudadanoService $ciudadanoService,
    ) {}

    /**
     * GET /admin/ciudadanos?estado=activas|inactivas
     *
     * Lista todas las cuentas (de cualquier rol), opcionalmente filtradas por estado.
     */
    public function index(FiltroCiudadanosRequest $request): View
    {
        return view('admin.ciudadanos.index', [
            'filtro' => $request->filtro(),
            'cuentas' => $this->ciudadanoService->listar(null, self::POR_PAGINA, $request->estado()),
            'idAdministrador' => $this->idAdministrador($request),
        ]);
    }

    /**
     * GET /admin/ciudadanos/crear
     *
     * Formulario de nueva cuenta. Solo ofrece los roles que el administrador puede crear.
     */
    public function create(): View
    {
        return view('admin.ciudadanos.create', [
            'roles' => [
                config('nopad.rol_gestor_id') => 'Gestor',
                config('nopad.rol_operativo_id') => 'Operativo',
            ],
        ]);
    }

    /**
     * POST /admin/ciudadanos
     *
     * Crea una cuenta de gestor u operativo, activa, y vuelve al listado.
     */
    public function store(CrearPersonalRequest $request): RedirectResponse
    {
        $cuenta = $this->ciudadanoService->registrarPersonal($request->validated());

        return redirect()->route('admin.ciudadanos.index')
            ->with('success', "La cuenta de {$cuenta->nombre_ciudadano} quedó creada.");
    }

    /**
     * PATCH /admin/ciudadanos/{id}/activar
     *
     * Vuelve a activar una cuenta inactiva.
     */
    public function activar(int $id): RedirectResponse
    {
        $cuenta = $this->ciudadanoService->activar($id);

        return redirect()->route('admin.ciudadanos.index')
            ->with('success', "La cuenta de {$cuenta->nombre_ciudadano} quedó activa.");
    }

    /**
     * DELETE /admin/ciudadanos/{id} (borrado lógico: la cuenta queda inactiva).
     */
    public function destroy(Request $request, int $id): RedirectResponse
    {
        $cuenta = $this->ciudadanoService->inactivarPorAdministrador($id, $this->idAdministrador($request));

        return redirect()->route('admin.ciudadanos.index')
            ->with('success', "La cuenta de {$cuenta->nombre_ciudadano} quedó inactiva.");
    }

    /**
     * Id del administrador con sesión abierta.
     */
    private function idAdministrador(Request $request): int
    {
        return (int) $request->user('ciudadano')->id_ciudadano;
    }
}
