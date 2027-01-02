<?php

use App\Models\User;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    Route::middleware('web')->post('/_prueba-vencida', fn () => throw new TokenMismatchException);
});

it('sends an expired login form back to the login screen instead of a 419 page', function () {
    $this->post('/_prueba-vencida', ['email' => 'a@example.test'])
        ->assertRedirect('/login')->assertSessionHasErrors('sesion');
});

it('returns a signed in user to the previous page', function () {
    $this->actingAs(User::factory()->create())->from('/accidentes')->post('/_prueba-vencida')
        ->assertRedirect('/accidentes')->assertSessionHas('error');
});

it('keeps the 419 status for background requests', function () {
    $this->postJson('/_prueba-vencida')->assertStatus(419);
});

it('keeps sessions for at least a week under its own cookie name', function () {
    expect(config('session.lifetime'))->toBeGreaterThanOrEqual(10080)
        ->and(config('session.cookie'))->toBe('csirus_session');
});
