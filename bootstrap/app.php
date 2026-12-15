<?php

use App\Http\Middleware\AddSecurityHeaders;
use App\Http\Middleware\CountVisitor;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(AddSecurityHeaders::class);
        $middleware->appendToGroup('web', CountVisitor::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();

/*
 * On DirectAdmin hosting the web root (public_html) sits outside the app
 * folder. APP_PUBLIC_PATH in .env points Laravel at it, either absolute or
 * relative to the app folder, so artisan commands and the site agree on it.
 */
$app->afterLoadingEnvironment(function (Application $app): void {
    $publicPath = env('APP_PUBLIC_PATH');

    if (! $publicPath) {
        return;
    }

    if (! str_starts_with($publicPath, '/')) {
        $publicPath = $app->basePath($publicPath);
    }

    if (is_dir($publicPath)) {
        $app->usePublicPath(realpath($publicPath));
    }
});

return $app;
