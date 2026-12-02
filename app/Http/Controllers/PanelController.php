<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Panel único (GET /panel). El menú cambia según el rol de quien inició sesión.
 */
class PanelController extends Controller
{
    public function index(Request $request): View
    {
        $ciudadano = $request->user('ciudadano');

        return view('panel.index', [
            'ciudadano' => $ciudadano,
            'rol' => $ciudadano->nombreRol(),
        ]);
    }
}
