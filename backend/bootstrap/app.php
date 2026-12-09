<?php

use App\Http\Middleware\EnsureActiveVerificationAdmin;
use App\Http\Middleware\EnsureFullyVerifiedStudent;
use App\Http\Middleware\EnsureStudentAccount;
use App\Http\Middleware\EnsureSuperAdmin;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        // Keep the frequent process liveness probe separate from /api/health,
        // which also opens a MySQL connection for the status page.
        health: '/health',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->statefulApi();
        $middleware->append(SecurityHeaders::class);
        $middleware->redirectGuestsTo(
            fn (Request $request): ?string => $request->is('api/*')
                ? null
                : rtrim((string) config('campus.frontend_url'), '/').'/login',
        );
        $middleware->alias([
            'verification.admin' => EnsureActiveVerificationAdmin::class,
            'student.account' => EnsureStudentAccount::class,
            'super.admin' => EnsureSuperAdmin::class,
            'verified.student' => EnsureFullyVerifiedStudent::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
