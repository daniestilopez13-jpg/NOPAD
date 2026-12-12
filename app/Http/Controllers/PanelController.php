<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Panel único (GET /panel). El menú cambia según el rol de quien inició sesión.
 */
class PanelController extends Controller
{
    /**
     * GET /panel
     *
     * Vista del panel con el ciudadano de la sesión y el nombre de su rol; la
     * vista elige las tarjetas según el rol.
     */
    public function index(Request $request): View
    {
        $ciudadano = $request->user('ciudadano');

        return view('panel.index', [
            'ciudadano' => $ciudadano,
            'rol' => $ciudadano->nombreRol(),
        ]);
    }
}
