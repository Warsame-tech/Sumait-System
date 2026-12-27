<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use App\Http\Middleware\CheckPermission;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
        then: function () {
            require __DIR__.'/../routes/biometric.php';
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {

        /*
        |--------------------------------------------------------------------------
        | CUSTOM MIDDLEWARE ALIASES
        |--------------------------------------------------------------------------
        |
        | Centralized permission enforcement for the
        | Dr. Sumait Hospital ERP.
        |
        | Supported permissions:
        |
        | can_view
        | can_create
        | can_edit
        | can_delete
        | can_approve
        | can_verify
        | can_post
        | can_reverse
        |
        */

        $middleware->alias([
            'permission' => CheckPermission::class,
        ]);

        // Users who must change their password can only reach the change page and logout.
        $middleware->web(append: [
            \App\Http\Middleware\EnsurePasswordChanged::class,
        ]);

    })
    ->withExceptions(function (Exceptions $exceptions): void {

        /*
        |--------------------------------------------------------------------------
        | EXCEPTION HANDLING
        |--------------------------------------------------------------------------
        |
        | Laravel handles authentication, authorization,
        | validation, and application exceptions.
        |
        | Existing exception handling is preserved.
        |
        */

    })
    ->create();
