<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Liga fija para entrar a la web desde Delphi: el token vive en tblusuarios.TokenWeb (mysql2)
 * y la cuenta web que abre es la que tiene ese usuario en users.usuario_delphi.
 */
class AccesoDelphi
{
    /** La columna de users existe (migración ya corrida). */
    public function disponible(): bool
    {
        return Schema::hasColumn('users', 'usuario_delphi');
    }

    /** Usuarios de Delphi libres, más el que ya tiene esta cuenta. */
    public function usuariosLibres(?User $cuenta = null): array
    {
        if (! $this->disponible()) {
            return [];
        }

        $ocupados = User::whereNotNull('usuario_delphi')
            ->when($cuenta, fn ($q) => $q->whereKeyNot($cuenta->getKey()))
            ->pluck('usuario_delphi')
            ->map(fn ($u) => mb_strtolower(trim($u)))
            ->all();

        try {
            return $this->tabla()->orderBy('Usuario')->pluck('Usuario')
                ->map(fn ($u) => trim((string) $u))
                ->reject(fn ($u) => $u === '' || in_array(mb_strtolower($u), $ocupados, true))
                ->values()->all();
        } catch (QueryException $e) {
            report($e);

            return [];
        }
    }

    /** Las cuentas administradoras y con doble factor siempre usan su contraseña. */
    public function permitido(User $cuenta): bool
    {
        return ! $cuenta->hasRole('Admin')
            && ! $cuenta->can('adminusers')
            && empty($cuenta->two_factor_secret);
    }

    public function token(string $usuario): ?string
    {
        try {
            return $this->tabla()->where('Usuario', $usuario)->value('TokenWeb') ?: null;
        } catch (QueryException $e) {
            report($e);

            return null;
        }
    }

    /** Crea un token nuevo; el anterior deja de servir. */
    public function generar(string $usuario): bool
    {
        try {
            return $this->tabla()->where('Usuario', $usuario)
                ->update(['TokenWeb' => bin2hex(random_bytes(32))]) === 1;
        } catch (QueryException $e) {
            report($e);

            return false;
        }
    }

    public function quitar(?string $usuario): bool
    {
        if (blank($usuario)) {
            return true;
        }

        try {
            $this->tabla()->where('Usuario', $usuario)->update(['TokenWeb' => null]);

            return true;
        } catch (QueryException $e) {
            report($e);

            return false;
        }
    }

    public function cuentaPorToken(string $token): ?User
    {
        if (! preg_match('/\A[0-9a-f]{64}\z/', $token) || ! $this->disponible()) {
            return null;
        }

        try {
            $usuarios = $this->tabla()->where('TokenWeb', $token)->limit(2)->pluck('Usuario');
        } catch (QueryException $e) {
            report($e);

            return null;
        }

        if ($usuarios->count() !== 1) {
            return null;
        }

        $cuenta = User::where('usuario_delphi', trim($usuarios->first()))->first();

        return $cuenta && $this->permitido($cuenta) ? $cuenta : null;
    }

    private function tabla()
    {
        return DB::connection('mysql2')->table('tblusuarios');
    }
}
