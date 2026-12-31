<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {

        $middleware->web(append: [\App\Http\Middleware\BlockArchiveCustomer::class]);

        $middleware->redirectGuestsTo('/login');
        $middleware->redirectUsersTo(function (Request $request) {
            $user = $request->user();
            return $user->dashboard_url ?? '/dashboard';
        });
        $middleware->append(\App\Http\Middleware\ConvertPersianNumbers::class);
        $middleware->append(\App\Http\Middleware\CheckMaintenanceMode::class);
        // Guest announcement state is written by the browser (localStorage
        // mirror + cookie). It is read by the server to suppress a dismissed
        // bar/popup on the next full page load, so it must stay unencrypted.
        $middleware->encryptCookies(except: ['ann_gs', 'ann_guest_id']);

        $middleware->alias([
            'is_admin' => \App\Http\Middleware\IsAdmin::class,
            'is_reseller' => \App\Http\Middleware\IsReseller::class,
            'is_customer' => \App\Http\Middleware\IsCustomer::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
