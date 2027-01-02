<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->trimStrings(except: ['qr']); // El QR es el valor exacto de catunidades.Unidad.
        //
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Sesión o token vencido: nunca dejar al usuario en la pantalla "419 Page Expired".
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\HttpException $e, \Illuminate\Http\Request $request) {
            if ($e->getStatusCode() !== 419 || $request->expectsJson()) {
                return null;
            }

            if (auth()->check()) {
                return redirect()->back()->withInput($request->except('_token', 'password', 'password_confirmation'))
                    ->with('error', 'La página estaba vencida. Intenta de nuevo.');
            }

            return redirect()->route('login')->withInput($request->only('email'))
                ->withErrors(['sesion' => 'La página estaba vencida. Vuelve a entrar.']);
        });
    })->create();
