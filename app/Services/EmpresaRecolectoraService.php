<?php

namespace App\Services;

use App\Models\EmpresaRecolectora;
use App\Repositories\Contracts\EmpresaRecolectoraRepositoryInterface;
use App\Repositories\Contracts\ResiduoRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

/**
 * Reglas de negocio de las empresas recolectoras.
 *
 *   - Por defecto hay dos: PromoAmbiental (ordinarios) y AguasdeBogota (especiales).
 *   - Se pueden registrar empresas nuevas (por ejemplo, una nueva licitación).
 *   - Nombre y NIT no pueden repetirse; el tipo de residuo debe existir.
 *   - Al actualizar solo se cambian el teléfono y el correo.
 */
class EmpresaRecolectoraService
{
    /**
     * Columnas que pueden quedar vacías; '' se guarda como NULL.
     *
     * @var array<int, string>
     */
    private const OPCIONALES = ['telefono', 'correo'];

    /**
     * Únicas columnas que se pueden cambiar al actualizar.
     *
     * @var array<int, string>
     */
    private const EDITABLES = ['telefono', 'correo'];

    /** Recibe los repositorios de empresas y de tipos de residuo. */
    public function __construct(
        private EmpresaRecolectoraRepositoryInterface $empresas,
        private ResiduoRepositoryInterface $residuos,
    ) {}

    /**
     * Todas las empresas, con el tipo de residuo que recolecta cada una.
     *
     * @return Collection<int, EmpresaRecolectora>
     */
    public function listar(): Collection
    {
        return $this->empresas->all(['residuo']);
    }

    /**
     * Una empresa con su tipo de residuo.
     *
     * @throws ModelNotFoundException Si no existe (Laravel responde 404).
     */
    public function obtener(int $idEmpresa): EmpresaRecolectora
    {
        return $this->empresas->find($idEmpresa, ['residuo'])
            ?? throw (new ModelNotFoundException)->setModel(EmpresaRecolectora::class, [$idEmpresa]);
    }

    /**
     * Empresas que recolectan un tipo de residuo.
     *
     * @return Collection<int, EmpresaRecolectora>
     */
    public function disponiblesPorTipo(int $idTipoResiduo): Collection
    {
        return $this->empresas->porTipoResiduo($idTipoResiduo);
    }

    /**
     * Registra una empresa nueva.
     *
     * @param  array<string, mixed>  $datos
     *
     * @throws ValidationException Nombre o NIT repetidos, o tipo de residuo inválido.
     */
    public function registrar(array $datos): EmpresaRecolectora
    {
        $datos = $this->normalizar($datos);

        $this->validarReglas($datos);

        return $this->empresas->create($datos);
    }

    /**
     * Actualiza solo el teléfono y el correo de la empresa.
     *
     * @param  array<string, mixed>  $datos
     *
     * @throws ModelNotFoundException Si la empresa no existe.
     */
    public function actualizar(int $idEmpresa, array $datos): EmpresaRecolectora
    {
        $datos = $this->normalizar(Arr::only($datos, self::EDITABLES));

        return $this->empresas->update($idEmpresa, $datos);
    }

    /**
     * Quita espacios, pasa el correo a minúsculas y convierte '' en NULL
     * en los campos opcionales.
     *
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    private function normalizar(array $datos): array
    {
        foreach ($datos as $campo => $valor) {
            if (is_string($valor)) {
                $datos[$campo] = trim($valor);
            }
        }

        if (isset($datos['correo'])) {
            $datos['correo'] = mb_strtolower($datos['correo']);
        }

        foreach (self::OPCIONALES as $campo) {
            if (array_key_exists($campo, $datos) && $datos[$campo] === '') {
                $datos[$campo] = null;
            }
        }

        return $datos;
    }

    /**
     * Reglas que dependen de la base de datos: nombre y NIT sin repetir y un
     * tipo de residuo válido. Junta todos los errores en una sola excepción.
     *
     * @param  array<string, mixed>  $datos
     *
     * @throws ValidationException
     */
    private function validarReglas(array $datos): void
    {
        $errores = [];

        if (! empty($datos['nombre']) && $this->empresas->existeNombre($datos['nombre'])) {
            $errores['nombre'] = 'Ya existe una empresa con este nombre.';
        }

        if (! empty($datos['nit']) && $this->empresas->existeNit($datos['nit'])) {
            $errores['nit'] = 'Ya existe una empresa con este NIT.';
        }

        if (empty($datos['id_tipo_residuo'])) {
            $errores['id_tipo_residuo'] = 'Debes elegir un tipo de residuo.';
        } elseif (! $this->esResiduoValido((int) $datos['id_tipo_residuo'])) {
            $errores['id_tipo_residuo'] = 'El tipo de residuo seleccionado no es válido.';
        }

        if ($errores) {
            throw ValidationException::withMessages($errores);
        }
    }

    /** Debe existir y ser uno de los dos tipos permitidos. */
    private function esResiduoValido(int $idTipoResiduo): bool
    {
        $residuo = $this->residuos->find($idTipoResiduo);

        return $residuo !== null
            && in_array($residuo->nombre_tipo_residuo, [
                config('nopad.residuo.ordinarios'),
                config('nopad.residuo.especiales'),
            ], true);
    }
}
