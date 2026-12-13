<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HealthCheckTest extends TestCase
{
    public function test_health_check_reports_ok_when_database_is_reachable(): void
    {
        $response = $this->getJson('/health');

        $response->assertOk()
            ->assertExactJson([
                'status' => 'ok',
                'checks' => ['database' => 'ok'],
            ]);
    }

    public function test_health_check_reports_unavailable_problem_when_database_is_unreachable(): void
    {
        config(['database.connections.mysql.host' => '127.0.0.1', 'database.connections.mysql.port' => 1]);
        DB::purge('mysql');

        $response = $this->getJson('/health');

        $this->assertProblem($response, 503, 'Serviço indisponível', 'O banco de dados não está acessível.', ['checks' => ['database' => 'fail']]);
    }
}
