<?php

namespace App\Services;

use App\Models\Ciudadano;
use App\Repositories\Contracts\CiudadanoRepositoryInterface;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Inicio y cierre de sesión de los ciudadanos (guard 'ciudadano').
 *
 * Todos los roles (ciudadano, gestor, administrador, operativo) entran por
 * este mismo guard; el rol se revisa después con $ciudadano->id_rol.
 *
 * El servicio:
 *   1. Revisa que no se hayan superado los intentos permitidos.
 *   2. Pide al repositorio el ciudadano por email + contraseña.
 *   3. Verifica que el ciudadano esté activo.
 *   4. Abre la sesión con el guard 'ciudadano'.
 */
class LoginService
{
    /** Recibe el repositorio de ciudadanos (busca por email y contraseña). */
    public function __construct(
        private CiudadanoRepositoryInterface $ciudadanos,
    ) {}

    /**
     * Inicia sesión.
     *
     * @param  string  $email  Email escrito en el formulario.
     * @param  string  $contrasena  Contraseña en texto plano.
     * @param  string  $ip  IP de quien intenta entrar ($request->ip()).
     *
     * @throws ValidationException Credenciales incorrectas, cuenta inactiva o demasiados intentos.
     */
    public function login(string $email, string $contrasena, string $ip): Ciudadano
    {
        $llave = $this->llaveIntentos($email, $ip);

        $this->verificarBloqueo($llave);

        $ciudadano = $this->ciudadanos->findByCredenciales($email, $contrasena);

        if (! $ciudadano) {
            RateLimiter::hit($llave, config('nopad.login_bloqueo_segundos'));

            // Mismo mensaje si el email no existe o si la clave está mal:
            // así no se revela qué emails están registrados.
            throw ValidationException::withMessages([
                'email_ciudadano' => 'El email o la contraseña son incorrectos.',
            ]);
        }

        if ((int) $ciudadano->estado_ciudadano !== config('nopad.estado_activo')) {
            throw ValidationException::withMessages([
                'email_ciudadano' => 'Tu cuenta está inactiva. Comunícate con el administrador.',
            ]);
        }

        RateLimiter::clear($llave);

        $this->guard()->login($ciudadano);

        // Nuevo id de sesión para evitar fijación de sesión.
        Session::regenerate();

        return $ciudadano;
    }

    /**
     * Cierra la sesión y descarta los datos de la sesión.
     */
    public function logout(): void
    {
        $this->guard()->logout();

        Session::invalidate();
        Session::regenerateToken();
    }

    /**
     * Ciudadano con sesión abierta, o null si nadie ha iniciado sesión.
     */
    public function ciudadanoActual(): ?Ciudadano
    {
        /** @var Ciudadano|null */
        return $this->guard()->user();
    }

    /**
     * Guard de sesión de NOPAD ('ciudadano', en config/auth.php): usa la
     * tabla t_ciudadano en lugar de la tabla users de Laravel.
     */
    private function guard(): StatefulGuard
    {
        return Auth::guard('ciudadano');
    }

    /**
     * Si ya se superaron los intentos permitidos (config nopad.login_max_intentos),
     * corta el login y dice cuántos segundos faltan para volver a intentar.
     *
     * @throws ValidationException
     */
    private function verificarBloqueo(string $llave): void
    {
        if (! RateLimiter::tooManyAttempts($llave, config('nopad.login_max_intentos'))) {
            return;
        }

        $segundos = RateLimiter::availableIn($llave);

        throw ValidationException::withMessages([
            'email_ciudadano' => "Demasiados intentos. Intenta de nuevo en {$segundos} segundos.",
        ]);
    }

    /**
     * Llave del contador de intentos: email + IP.
     */
    private function llaveIntentos(string $email, string $ip): string
    {
        return 'login-ciudadano:'.Str::lower(trim($email)).'|'.$ip;
    }
}
