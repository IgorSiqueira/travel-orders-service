<?php

namespace Tests\Feature;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

class ErrorResponseTest extends TestCase
{
    public function test_unknown_route_returns_not_found_problem_even_without_json_accept_header(): void
    {
        $response = $this->get('/api/v1/rota-inexistente');

        $this->assertProblem($response, 404, 'Recurso não encontrado', 'O recurso solicitado não foi encontrado.');
    }

    public function test_wrong_http_method_returns_method_not_allowed_problem_with_allowed_methods(): void
    {
        $response = $this->postJson('/health');

        $this->assertProblem($response, 405, 'Método não permitido', 'O método HTTP usado não é permitido para este recurso.');
        $response->assertHeader('Allow', 'GET, HEAD');
    }

    public function test_unexpected_error_returns_internal_error_problem_without_leaking_details(): void
    {
        config(['app.debug' => true]);
        Route::get('/api/v1/falha-inesperada', fn () => throw new RuntimeException('segredo interno'));

        $response = $this->get('/api/v1/falha-inesperada');

        $this->assertProblem($response, 500, 'Erro interno do servidor', 'Ocorreu um erro inesperado. Tente novamente mais tarde.');
    }

    public function test_aborted_request_returns_problem_with_matching_status(): void
    {
        Route::get('/api/v1/proibido', fn () => abort(403));

        $response = $this->get('/api/v1/proibido');

        $this->assertProblem($response, 403, 'Acesso negado', 'Você não tem permissão para realizar esta ação.');
    }

    public function test_aborted_request_with_unmapped_status_keeps_status_with_generic_problem(): void
    {
        Route::get('/api/v1/bule', fn () => abort(418));

        $response = $this->get('/api/v1/bule');

        $this->assertProblem($response, 418, 'Erro na requisição', 'Não foi possível processar a requisição.');
    }

    public function test_unauthenticated_request_returns_unauthorized_problem(): void
    {
        Route::get('/api/v1/protegido', fn () => throw new AuthenticationException);

        $response = $this->get('/api/v1/protegido');

        $this->assertProblem($response, 401, 'Não autenticado', 'É preciso enviar um token de acesso válido.');
    }

    public function test_invalid_input_returns_unprocessable_problem_with_errors_per_field(): void
    {
        Route::post('/api/v1/validado', fn (Request $request) => $request->validate(['nome' => 'required']));

        $response = $this->post('/api/v1/validado', []);

        $response->assertUnprocessable()
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('type', 'about:blank')
            ->assertJsonPath('title', 'Dados inválidos')
            ->assertJsonPath('status', 422)
            ->assertJsonPath('detail', 'Um ou mais campos são inválidos.')
            ->assertJsonPath('errors.nome', ['O campo nome é obrigatório.']);
    }
}
