<?php

namespace App\Http;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;
use TravelOrders\Application\Identity\IdentityProviderUnavailable;
use TravelOrders\Application\TravelOrder\TravelOrderNotFound;
use TravelOrders\Domain\TravelOrder\DecisionNotAllowed;
use TravelOrders\Domain\TravelOrder\OnlyAnAdministratorDecides;
use TravelOrders\Domain\TravelOrder\RequesterCannotDecide;
use TravelOrders\Domain\TravelOrder\TravelOrderIsNoLongerRequested;

/**
 * Resposta de erro no formato RFC 9457 (Problem Details for HTTP APIs).
 */
final class ProblemDetails
{
    /**
     * Título e detalhe padrão de cada status, em pt-BR.
     */
    private const MESSAGES = [
        400 => ['Requisição inválida', 'A requisição não pôde ser interpretada.'],
        401 => ['Não autenticado', 'É preciso enviar um token de acesso válido.'],
        403 => ['Acesso negado', 'Você não tem permissão para realizar esta ação.'],
        404 => ['Recurso não encontrado', 'O recurso solicitado não foi encontrado.'],
        405 => ['Método não permitido', 'O método HTTP usado não é permitido para este recurso.'],
        409 => ['Conflito', 'A ação conflita com o estado atual do recurso.'],
        422 => ['Dados inválidos', 'Um ou mais campos são inválidos.'],
        429 => ['Muitas requisições', 'Limite de requisições atingido. Tente novamente mais tarde.'],
        500 => ['Erro interno do servidor', 'Ocorreu um erro inesperado. Tente novamente mais tarde.'],
        503 => ['Serviço indisponível', 'O serviço está temporariamente indisponível.'],
    ];

    private const FALLBACK = ['Erro na requisição', 'Não foi possível processar a requisição.'];

    public static function fromThrowable(Throwable $exception): JsonResponse
    {
        return match (true) {
            $exception instanceof ValidationException => self::response(422, extensions: ['errors' => $exception->errors()]),
            $exception instanceof AuthenticationException => self::response(401, headers: ['WWW-Authenticate' => 'Bearer']),
            $exception instanceof DecisionNotAllowed => self::response(403, self::decisionNotAllowedDetail($exception)),
            $exception instanceof TravelOrderNotFound => self::response(404),
            $exception instanceof TravelOrderIsNoLongerRequested => self::response(409, 'O Pedido de Viagem já recebeu uma Decisão e não está mais Solicitado.'),
            $exception instanceof IdentityProviderUnavailable => self::response(503, 'O serviço de autenticação está temporariamente indisponível.'),
            $exception instanceof HttpExceptionInterface => self::response($exception->getStatusCode(), headers: $exception->getHeaders()),
            default => self::response(500),
        };
    }

    private static function decisionNotAllowedDetail(DecisionNotAllowed $exception): ?string
    {
        return match (true) {
            $exception instanceof OnlyAnAdministratorDecides => 'Só um Administrador pode aprovar ou cancelar um Pedido de Viagem.',
            $exception instanceof RequesterCannotDecide => 'Você não pode aprovar nem cancelar um Pedido de Viagem do qual é o Solicitante.',
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $extensions
     * @param  array<string, string>  $headers
     */
    public static function response(int $status, ?string $detail = null, array $extensions = [], array $headers = []): JsonResponse
    {
        [$title, $defaultDetail] = self::MESSAGES[$status] ?? self::FALLBACK;

        return new JsonResponse(
            [
                'type' => 'about:blank',
                'title' => $title,
                'status' => $status,
                'detail' => $detail ?? $defaultDetail,
                ...$extensions,
            ],
            $status,
            [...$headers, 'Content-Type' => 'application/problem+json'],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );
    }
}
