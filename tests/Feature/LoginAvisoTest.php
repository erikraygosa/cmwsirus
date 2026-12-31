<?php

use App\Models\User;

it('warns about a wrong password and keeps the typed email', function () {
    $user = User::factory()->create();

    $this->from('/login')->followingRedirects()
        ->post('/login', ['email' => $user->email, 'password' => 'incorrecta'])
        ->assertSee('Correo o contraseña incorrectos.')
        ->assertSee('value="'.$user->email.'"', false);
    $this->assertGuest();
});

it('shows no warning on a clean login screen', function () {
    $this->get('/login')->assertOk()->assertDontSee('role="alert"', false);
});
