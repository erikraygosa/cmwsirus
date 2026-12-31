<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AccesoDelphi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class AccesoDelphiController extends Controller
{
    public function __construct(private AccesoDelphi $acceso) {}

    public function entrar(Request $request, string $token)
    {
        $cuenta = $this->acceso->cuentaPorToken($token);

        if (! $cuenta) {
            return redirect()->route('login')
                ->withErrors(['acceso' => 'La liga de acceso no es válida. Entra con tu correo y contraseña o pide una nueva al administrador.'])
                ->withHeaders(['Referrer-Policy' => 'no-referrer', 'Cache-Control' => 'no-store']);
        }

        // Cierra lo que hubiera abierto en este navegador antes de entrar con la cuenta de la liga.
        $request->session()->invalidate();
        Auth::guard('web')->login($cuenta);
        $request->session()->regenerate();
        Log::info('Acceso desde Delphi', ['user_id' => $cuenta->id, 'ip' => $request->ip()]);

        return redirect('/dashboard')
            ->withHeaders(['Referrer-Policy' => 'no-referrer', 'Cache-Control' => 'no-store']);
    }

    public function generar(string $id)
    {
        $cuenta = User::findOrFail($id);

        if (blank($cuenta->usuario_delphi)) {
            return back()->with('error', 'Primero asigna el usuario de Delphi y guarda los cambios.');
        }
        if (! $this->acceso->permitido($cuenta)) {
            return back()->with('error', 'Las cuentas administradoras o con doble factor entran solo con contraseña.');
        }
        if (! $this->acceso->generar($cuenta->usuario_delphi)) {
            return back()->with('error', 'No se pudo guardar el token. Revisa que exista la columna TokenWeb en tblusuarios.');
        }

        return back()->with('success', 'Acceso desde Delphi generado. La liga anterior ya no sirve.');
    }

    public function quitar(string $id)
    {
        $cuenta = User::findOrFail($id);

        return $this->acceso->quitar($cuenta->usuario_delphi)
            ? back()->with('success', 'Acceso desde Delphi desactivado.')
            : back()->with('error', 'No se pudo quitar el acceso. Intenta de nuevo.');
    }
}
