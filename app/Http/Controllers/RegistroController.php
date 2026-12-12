<?php

namespace App\Http\Controllers;

use App\Http\Requests\RegistroRequest;
use App\Services\CiudadanoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Registro público de ciudadanos.
 *
 * Siempre crea el rol ciudadano: RegistroRequest no deja pasar id_rol y
 * CiudadanoService asigna el rol ciudadano cuando no llega ninguno.
 */
class RegistroController extends Controller
{
    /** Recibe el Service de ciudadanos. */
    public function __construct(
        private CiudadanoService $ciudadanoService,
    ) {}

    /**
     * GET /registro
     *
     * Formulario de registro.
     */
    public function create(): View
    {
        return view('auth.registro');
    }

    /**
     * POST /registro
     *
     * Crea la cuenta (activa, con rol ciudadano) y lleva al login con un
     * mensaje. Un email repetido vuelve al formulario con el error.
     */
    public function store(RegistroRequest $request): RedirectResponse
    {
        $this->ciudadanoService->registrar($request->validated());

        return redirect()->route('login')
            ->with('success', 'Tu cuenta quedó creada. Ya puedes iniciar sesión.');
    }
}
