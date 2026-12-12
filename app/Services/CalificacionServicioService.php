<?php

namespace App\Services;

use App\Models\CalificacionServicio;
use App\Models\Solicitud;
use App\Repositories\Contracts\CalificacionServicioRepositoryInterface;
use App\Repositories\Contracts\SolicitudRepositoryInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

/**
 * Reglas de negocio de la calificación del servicio.
 *
 *   - La puntuación es obligatoria y va de 1 a 5.
 *   - Solo se califica una solicitud cerrada.
 *   - Solo una calificación por solicitud.
 *   - La hace el ciudadano que creó la solicitud.
 */
class CalificacionServicioService
{
    /** Error que ve el ciudadano si la solicitud ya tiene calificación. */
    private const YA_CALIFICADA = 'Esta solicitud ya fue calificada.';

    /** Recibe los repositorios de calificaciones y de solicitudes. */
    public function __construct(
        private CalificacionServicioRepositoryInterface $calificaciones,
        private SolicitudRepositoryInterface $solicitudes,
    ) {}

    /**
     * La calificación de una solicitud.
     *
     * @throws ModelNotFoundException Si la solicitud aún no tiene calificación.
     */
    public function obtener(int $idSolicitud): CalificacionServicio
    {
        return $this->calificaciones->findBySolicitud($idSolicitud)
            ?? throw (new ModelNotFoundException)->setModel(CalificacionServicio::class, [$idSolicitud]);
    }

    /**
     * Califica una solicitud cerrada.
     *
     * Con un doble clic, las dos peticiones pueden pasar la revisión de "ya fue
     * calificada" antes de que alguna guarde. La restricción UNIQUE de la tabla
     * frena la segunda, que recibe el mismo error de validación.
     *
     * @param  array<string, mixed>  $datos  'puntuacion' y, opcional, 'comentario'.
     *
     * @throws ModelNotFoundException Si la solicitud no existe.
     * @throws AuthorizationException Si quien califica no es el dueño de la solicitud.
     * @throws ValidationException Solicitud no cerrada, ya calificada o puntuación inválida.
     */
    public function calificar(int $idSolicitud, int $idCiudadano, array $datos): CalificacionServicio
    {
        $solicitud = $this->solicitudes->find($idSolicitud)
            ?? throw (new ModelNotFoundException)->setModel(Solicitud::class, [$idSolicitud]);

        if ((int) $solicitud->id_ciudadano !== $idCiudadano) {
            throw new AuthorizationException('Solo quien creó la solicitud puede calificarla.');
        }

        $datos = $this->normalizar($datos);
        $errores = [];

        if ($solicitud->estado_solicitud !== config('nopad.estado_solicitud.cerrada')) {
            $errores['id_solicitud'] = 'Solo se puede calificar una solicitud cerrada.';
        } elseif ($this->calificaciones->existeParaSolicitud($idSolicitud)) {
            $errores['id_solicitud'] = self::YA_CALIFICADA;
        }

        // filter_var acepta "4" (así llega del formulario) y rechaza "4.5" o "abc".
        $puntuacion = isset($datos['puntuacion'])
            ? filter_var($datos['puntuacion'], FILTER_VALIDATE_INT)
            : false;

        if ($puntuacion === false
            || $puntuacion < config('nopad.calificacion_min')
            || $puntuacion > config('nopad.calificacion_max')) {
            $errores['puntuacion'] = 'La puntuación es obligatoria y debe estar entre '
                .config('nopad.calificacion_min').' y '.config('nopad.calificacion_max').'.';
        }

        if (isset($datos['comentario'])
            && mb_strlen($datos['comentario']) > config('nopad.calificacion_comentario_max')) {
            $errores['comentario'] = 'El comentario no puede superar '
                .config('nopad.calificacion_comentario_max').' caracteres.';
        }

        if ($errores) {
            throw ValidationException::withMessages($errores);
        }

        try {
            return $this->calificaciones->create([
                'id_solicitud' => $idSolicitud,
                'puntuacion' => $puntuacion,
                'comentario' => $datos['comentario'] ?? null,
                'fecha_calificacion' => now()->toDateString(),
            ]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['id_solicitud' => self::YA_CALIFICADA]);
        }
    }

    /**
     * Quita espacios y convierte el comentario vacío en NULL.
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

        if (array_key_exists('comentario', $datos) && $datos['comentario'] === '') {
            $datos['comentario'] = null;
        }

        return $datos;
    }
}
