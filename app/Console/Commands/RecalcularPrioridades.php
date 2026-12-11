<?php

namespace App\Console\Commands;

use App\Services\SolicitudService;
use Illuminate\Console\Command;

/**
 * Recalcula la prioridad de las solicitudes pendientes según las horas que
 * llevan creadas (hasta 12 h baja, hasta 24 h media, más de 24 h alta).
 *
 * Se programa en routes/console.php para que corra cada hora.
 */
class RecalcularPrioridades extends Command
{
    protected $signature = 'nopad:recalcular-prioridades';

    protected $description = 'Recalcula la prioridad de las solicitudes pendientes según su antigüedad';

    /**
     * Ejecuta el recálculo y muestra cuántas solicitudes cambiaron de prioridad.
     *
     * @return int Código de salida (0 = sin errores).
     */
    public function handle(SolicitudService $solicitudes): int
    {
        $cambiadas = $solicitudes->recalcularPrioridades();

        $this->info("Prioridades actualizadas: {$cambiadas}");

        return self::SUCCESS;
    }
}
