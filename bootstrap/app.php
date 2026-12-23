<?php

use App\Http\Middleware\AdminOnly;
use App\Http\Middleware\EnsureGuestToken;
use App\Http\Middleware\EnsureNotBlocked;
use App\Http\Middleware\SeoHeaders;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');
        $middleware->encryptCookies(except: ['wi_guest']);
        $middleware->web(append: [
            EnsureGuestToken::class,
            SetLocale::class,
            EnsureNotBlocked::class,
            SeoHeaders::class,
        ]);
        $middleware->alias(['admin' => AdminOnly::class]);
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => \App\Support\Seo::url('home'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
