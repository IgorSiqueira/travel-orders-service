<?php

use App\Http\Controllers\HealthController;
use App\Http\ProblemDetails;
use App\Http\TravelOrderRuleViolationMapper;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Support\Facades\Route;
use TravelOrders\Application\TravelOrder\TravelOrderNotFound;
use TravelOrders\Domain\TravelOrder\DecisionNotAllowed;
use TravelOrders\Domain\TravelOrder\TravelOrderIsNoLongerRequested;
use TravelOrders\Domain\TravelOrder\TravelOrderRuleViolation;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        then: function (): void {
            Route::get('/health', HealthController::class);
        },
    )
    // Necessário mesmo que não houvesse configuração: registra os grupos de middleware padrão (como o
    // "api" das rotas de /api/v1) e os globais, como o TrimStrings que remove espaços das entradas.
    ->withMiddleware(function (Middleware $middleware): void {
        // Toda rota de /api/v1 exige um token de acesso do Keycloak (guard "api"); o /health fica fora do grupo.
        $middleware->api(append: ['auth:api']);

        // Não há página de login para onde mandar quem não está autenticado: a resposta é sempre 401.
        $middleware->redirectGuestsTo(null);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Regra do agregado violada pelos dados enviados: vira 422 no campo correspondente.
        $exceptions->map(fn (TravelOrderRuleViolation $violation) => TravelOrderRuleViolationMapper::toValidationException($violation));
        // Respostas esperadas, traduzidas em ProblemDetails (403, 404 e 409), e não erros do serviço: nada a registrar no log.
        $exceptions->dontReport([TravelOrderIsNoLongerRequested::class, TravelOrderNotFound::class]);
        $exceptions->dontReport([DecisionNotAllowed::class]);
        $exceptions->render(fn (Throwable $exception) => ProblemDetails::fromThrowable($exception));
    })->create();
