<?php

use App\Http\Controllers\HealthController;
use App\Http\Middleware\AuthenticateWithKeycloak;
use App\Http\ProblemDetails;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        then: function (): void {
            Route::get('/health', HealthController::class);
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Toda rota de /api/v1 exige um token de acesso do Keycloak; o /health fica fora do grupo.
        $middleware->api(append: [AuthenticateWithKeycloak::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(fn (Throwable $exception) => ProblemDetails::fromThrowable($exception));
    })->create();
