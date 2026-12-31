<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Liga fija para entrar a la web desde Delphi: el token vive en tblusuariostoken (mysql2),
 * aparte de tblusuarios, y abre la cuenta que tiene ese usuario en users.usuario_delphi.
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
            return $this->tokens()->where('Usuario', $usuario)->value('TokenWeb') ?: null;
        } catch (QueryException $e) {
            report($e);

            return null;
        }
    }

    /** Crea un token nuevo; el anterior deja de servir. */
    public function generar(string $usuario): bool
    {
        try {
            if (! $this->tabla()->where('Usuario', $usuario)->exists()) {
                return false;
            }

            return $this->tokens()->updateOrInsert(['Usuario' => $usuario], ['TokenWeb' => bin2hex(random_bytes(32))]);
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
            $this->tokens()->where('Usuario', $usuario)->delete();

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
            $usuario = $this->tokens()->where('TokenWeb', $token)->value('Usuario');
            // Un usuario borrado en Delphi pierde el acceso aunque quede su token.
            if ($usuario === null || ! $this->tabla()->where('Usuario', $usuario)->exists()) {
                return null;
            }
        } catch (QueryException $e) {
            report($e);

            return null;
        }

        $cuenta = User::where('usuario_delphi', trim($usuario))->first();

        return $cuenta && $this->permitido($cuenta) ? $cuenta : null;
    }

    private function tabla()
    {
        return DB::connection('mysql2')->table('tblusuarios');
    }

    private function tokens()
    {
        return DB::connection('mysql2')->table('tblusuariostoken');
    }
}
