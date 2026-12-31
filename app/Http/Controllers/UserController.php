<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AccesoDelphi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $busqueda = $request->input('q');

        $users = User::with('roles')
            ->when($busqueda, fn($q) => $q->where('name', 'like', "%{$busqueda}%")
                ->orWhere('email', 'like', "%{$busqueda}%"))
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return view('users.index', compact('users', 'busqueda'));
    }

    public function create()
    {
        $roles = Role::orderBy('name')->get();
        $usuariosDelphi = app(AccesoDelphi::class)->usuariosLibres();
        return view('users.create', compact('roles', 'usuariosDelphi'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'name'     => ['required', 'string', 'max:255'],
            'email'    => ['required', 'email', 'unique:users,email'],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
            'roles'    => ['nullable', 'array'],
        ] + $this->reglaUsuarioDelphi($request));

        $user = User::create([
            'name'     => $request->name,
            'email'    => $request->email,
            'password' => Hash::make($request->password),
        ]);

        if ($request->filled('usuario_delphi')) {
            // Asignar nunca hereda un token anterior: la liga se genera a propósito.
            app(AccesoDelphi::class)->quitar($request->usuario_delphi);
            $user->update(['usuario_delphi' => $request->usuario_delphi]);
        }

        $user->roles()->sync($request->roles ?? []);

        return redirect()->route('users.index')
            ->with('success', "Usuario {$user->name} creado correctamente.");
    }

    public function edit($id)
    {
        $user  = User::with('roles')->findOrFail($id);
        $roles = Role::orderBy('name')->get();
        $acceso = app(AccesoDelphi::class);
        $usuariosDelphi = $acceso->usuariosLibres($user);
        $token = $user->usuario_delphi ? $acceso->token($user->usuario_delphi) : null;
        $ligaDelphi = $token ? secure_url('/acceso/'.$token) : null;
        $ligaPermitida = $acceso->permitido($user);
        return view('users.edit', compact('user', 'roles', 'usuariosDelphi', 'ligaDelphi', 'ligaPermitida'));
    }

    public function update(Request $request, string $id)
    {
        $user = User::findOrFail($id);

        $request->validate([
            'name'     => ['required', 'string', 'max:255'],
            'email'    => ['required', 'email', "unique:users,email,{$id}"],
            'password' => ['nullable', 'confirmed', Rules\Password::defaults()],
            'roles'    => ['nullable', 'array'],
        ] + $this->reglaUsuarioDelphi($request, $user));

        $data = ['name' => $request->name, 'email' => $request->email];
        if ($request->filled('password')) {
            $data['password'] = Hash::make($request->password);
        }

        // El campo solo viene cuando la pantalla pudo leer los usuarios de Delphi.
        if ($request->has('usuario_delphi') && $request->usuario_delphi !== $user->usuario_delphi) {
            $acceso = app(AccesoDelphi::class);
            if (! $acceso->quitar($user->usuario_delphi) || ! $acceso->quitar($request->usuario_delphi)) {
                return back()->withInput()->with('error', 'No se pudo cambiar el usuario de Delphi. Intenta de nuevo.');
            }
            $data['usuario_delphi'] = $request->usuario_delphi;
        }

        $user->update($data);
        $user->roles()->sync($request->roles ?? []);

        return redirect()->route('users.index')
            ->with('success', "Usuario {$user->name} actualizado.");
    }

    public function destroy($id)
    {
        $user = User::findOrFail($id);

        if ($user->id === auth()->id()) {
            return back()->with('error', 'No puedes eliminar tu propia cuenta.');
        }

        if (! app(AccesoDelphi::class)->quitar($user->usuario_delphi)) {
            return back()->with('error', 'No se pudo quitar su acceso desde Delphi. Intenta de nuevo.');
        }

        $user->delete();

        return redirect()->route('users.index')
            ->with('success', 'Usuario eliminado.');
    }

    private function reglaUsuarioDelphi(Request $request, ?User $user = null): array
    {
        if (! $request->filled('usuario_delphi')) {
            return [];
        }

        return ['usuario_delphi' => ['string', Rule::in(app(AccesoDelphi::class)->usuariosLibres($user))]];
    }
}
