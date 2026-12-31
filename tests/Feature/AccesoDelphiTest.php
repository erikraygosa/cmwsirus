<?php

use App\Models\User;
use App\Services\AccesoDelphi;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    // mysql2 se sustituye por SQLite en memoria: el .env local apunta a producción.
    config(['database.connections.mysql2' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
    DB::purge('mysql2');
    Schema::connection('mysql2')->create('tblusuarios', function (Blueprint $t) {
        $t->string('Usuario', 30);
    });
    Schema::connection('mysql2')->create('tblusuariostoken', function (Blueprint $t) {
        $t->string('Usuario', 30)->primary();
        $t->string('TokenWeb', 64)->unique();
    });
    DB::connection('mysql2')->table('tblusuarios')->insert([['Usuario' => 'caseta'], ['Usuario' => 'nocturno']]);
    Permission::query()->create(['name' => 'adminusers', 'guard_name' => 'web', 'description' => 'adminusers']);
});

function cuentaConLiga(array $extra = []): array
{
    $user = User::factory()->create(['usuario_delphi' => 'caseta']);
    $user->forceFill($extra)->save();
    app(AccesoDelphi::class)->generar('caseta');

    return [$user, app(AccesoDelphi::class)->token('caseta')];
}

function administrador(): User
{
    $admin = User::factory()->create();
    $admin->givePermissionTo('adminusers');

    return $admin;
}

it('signs in the assigned account with a valid token', function () {
    [$user, $token] = cuentaConLiga();

    expect($token)->toMatch('/\A[0-9a-f]{64}\z/');
    $this->get("/acceso/$token")->assertRedirect('/dashboard')->assertHeader('Referrer-Policy', 'no-referrer');
    $this->assertAuthenticatedAs($user);
});

it('rejects unknown, malformed, revoked and unassigned tokens', function () {
    [$user, $token] = cuentaConLiga();

    foreach ([str_repeat('a', 64), 'abc', strtoupper($token)] as $malo) {
        $this->get("/acceso/$malo")->assertRedirect('/login')->assertSessionHasErrors('acceso');
    }
    app(AccesoDelphi::class)->generar('caseta');
    $this->get("/acceso/$token")->assertRedirect('/login');

    $nuevo = app(AccesoDelphi::class)->token('caseta');
    $user->update(['usuario_delphi' => null]);
    $this->get("/acceso/$nuevo")->assertRedirect('/login');
    $this->assertGuest();
});

it('never signs in administrators or two factor accounts', function () {
    [$user, $token] = cuentaConLiga(['two_factor_secret' => 'x']);
    $this->get("/acceso/$token")->assertRedirect('/login');

    $user->forceFill(['two_factor_secret' => null])->save();
    Role::query()->create(['name' => 'Admin', 'guard_name' => 'web']);
    $user->assignRole('Admin');
    $this->get("/acceso/$token")->assertRedirect('/login');
    $this->assertGuest();
});

it('lets only user administrators generate or remove access', function () {
    $user = User::factory()->create(['usuario_delphi' => 'caseta']);

    $this->actingAs($user)->post("/users/{$user->id}/acceso-delphi")->assertForbidden();
    expect(app(AccesoDelphi::class)->token('caseta'))->toBeNull();

    $this->actingAs(administrador())->post("/users/{$user->id}/acceso-delphi")->assertSessionHas('success');
    expect(app(AccesoDelphi::class)->token('caseta'))->not->toBeNull();

    $this->delete("/users/{$user->id}/acceso-delphi")->assertSessionHas('success');
    expect(app(AccesoDelphi::class)->token('caseta'))->toBeNull();
});

it('revokes the token when the assignment changes or the account is deleted', function () {
    [$user] = cuentaConLiga();
    $this->actingAs(administrador());
    $datos = ['name' => $user->name, 'email' => $user->email];

    $this->put("/users/{$user->id}", $datos + ['usuario_delphi' => 'nocturno'])->assertSessionHasNoErrors();
    expect($user->fresh()->usuario_delphi)->toBe('nocturno');
    expect(app(AccesoDelphi::class)->token('caseta'))->toBeNull();

    app(AccesoDelphi::class)->generar('nocturno');
    $this->delete("/users/{$user->id}");
    expect(app(AccesoDelphi::class)->token('nocturno'))->toBeNull();
});

it('does not allow two accounts to share a Delphi user', function () {
    cuentaConLiga();
    $otra = User::factory()->create();

    $this->actingAs(administrador())
        ->put("/users/{$otra->id}", ['name' => $otra->name, 'email' => $otra->email, 'usuario_delphi' => 'caseta'])
        ->assertSessionHasErrors('usuario_delphi');
    expect(app(AccesoDelphi::class)->usuariosLibres($otra))->toBe(['nocturno']);
});

it('stops working when the user is deleted in Delphi', function () {
    [, $token] = cuentaConLiga();
    DB::connection('mysql2')->table('tblusuarios')->where('Usuario', 'caseta')->delete();

    $this->get("/acceso/$token")->assertRedirect('/login');
    $this->assertGuest();
});
