<?php

use App\Models\User;
use Spatie\Permission\Models\Permission;

beforeEach(function () {
    foreach (['accidentes', 'horararios', 'horarariosope', 'combustible_ver', 'combustible_exportar'] as $name) {
        Permission::query()->create(['name' => $name, 'guard_name' => 'web', 'description' => $name]);
    }
});

it('keeps a fuel-only account out of every other module', function () {
    $user = User::factory()->create();
    $user->givePermissionTo(['combustible_ver', 'combustible_exportar']);
    $this->actingAs($user);

    foreach ([
        ['GET', '/imagenes'], ['POST', '/imagenes/adjuntos'], ['DELETE', '/imagenes/folio/1'], ['DELETE', '/imagenes/adjuntos/1'],
        ['POST', '/imagenesAccidente'], ['DELETE', '/imagenesAccidente/1'], ['POST', '/accidentes/actualizarestado'],
        ['GET', '/accidentes/generarpdf'], ['POST', '/registro/1/actualizar'], ['POST', '/update-record'],
        ['GET', '/accidentes'], ['GET', '/horarios'], ['GET', '/expedientes'], ['GET', '/users'], ['GET', '/reset'],
        ['GET', '/combustible/crear'], ['POST', '/combustible/cargas'], ['GET', '/combustible/cargas/1/editar'],
        ['PUT', '/combustible/cargas/1'], ['POST', '/combustible/cargas/1/cancelar'], ['GET', '/combustible/auditoria'],
        ['GET', '/combustible/precios'], ['POST', '/combustible/precios'], ['DELETE', '/combustible/precios/2026-01-01'],
    ] as [$method, $url]) {
        expect($this->json($method, $url)->status())->toBe(403, "$method $url");
    }
    $this->get('/dashboard')->assertRedirect('/combustible');
});

it('lets each permission still reach its own module routes', function () {
    $user = User::factory()->create();
    $user->givePermissionTo(['accidentes', 'horararios', 'horarariosope']);
    $this->actingAs($user);

    foreach ([['POST', '/imagenes/adjuntos'], ['POST', '/imagenesAccidente']] as [$method, $url]) {
        // Imágenes tiene además reglas propias por rol; aquí sólo importa el candado de la ruta.
        expect($this->json($method, $url)->getContent())->not->toContain('This action is unauthorized');
    }
});
