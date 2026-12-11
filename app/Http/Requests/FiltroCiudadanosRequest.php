<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Filtro del listado de cuentas del administrador:
 * GET /admin/ciudadanos?estado=activas|inactivas
 *
 * Si el estado no es válido vuelve al listado sin filtro con el error; así un
 * enlace mal escrito no puede quedar redirigiéndose a sí mismo.
 */
class FiltroCiudadanosRequest extends FormRequest
{
    /**
     * Valor del filtro en la URL => valor de t_ciudadano.estado_ciudadano.
     *
     * @var array<string, string>
     */
    private const ESTADOS = [
        'activas' => 'nopad.estado_activo',
        'inactivas' => 'nopad.estado_inactivo',
    ];

    /**
     * Ruta a la que vuelve cuando el filtro no es válido.
     *
     * @var string
     */
    protected $redirectRoute = 'admin.ciudadanos.index';

    /**
     * La ruta ya exige auth:ciudadano y rol:administrador.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'estado' => ['nullable', 'string', 'in:'.implode(',', array_keys(self::ESTADOS))],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'estado.in' => 'Elige un estado de la lista.',
        ];
    }

    /**
     * Filtro elegido tal como va en la URL (activas, inactivas) o null para todas.
     */
    public function filtro(): ?string
    {
        return $this->validated('estado');
    }

    /**
     * Estado de la tabla que corresponde al filtro: 1 activas, 0 inactivas,
     * null si se piden todas las cuentas.
     */
    public function estado(): ?int
    {
        $filtro = $this->filtro();

        return $filtro === null ? null : (int) config(self::ESTADOS[$filtro]);
    }
}
