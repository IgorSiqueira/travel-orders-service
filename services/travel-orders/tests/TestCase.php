<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

abstract class TestCase extends BaseTestCase
{
    /**
     * Verifica uma resposta de erro no formato Problem Details.
     *
     * @param  TestResponse<Response>  $response
     * @param  array<string, mixed>  $extensions
     */
    protected function assertProblem(TestResponse $response, int $status, string $title, string $detail, array $extensions = []): void
    {
        $response->assertStatus($status)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertExactJson([
                'type' => 'about:blank',
                'title' => $title,
                'status' => $status,
                'detail' => $detail,
                ...$extensions,
            ]);
    }
}
