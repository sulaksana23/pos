<?php

use App\Http\Middleware\AdminOrKasirPage;
use App\Http\Middleware\CloseShiftFirst;
use App\Http\Middleware\EnsureActive;
use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\EnsureServesTables;
use App\Http\Middleware\EnsureSuperadmin;
use App\Http\Middleware\UseBranch;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            EnsureActive::class,
            UseBranch::class,
        ]);

        // Cabang harus diketahui sebelum model di route dicari.
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: UseBranch::class);

        $middleware->alias([
            'admin' => EnsureAdmin::class,
            'admin-or-kasir' => AdminOrKasirPage::class,
            'close-shift-first' => CloseShiftFirst::class,
            'superadmin' => EnsureSuperadmin::class,
            'serves-tables' => EnsureServesTables::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
