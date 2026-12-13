<?php

namespace App\Http\Controllers;

use App\Http\ProblemDetails;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\JsonResponse;
use Throwable;

class HealthController
{
    public function __invoke(ConnectionInterface $database): JsonResponse
    {
        try {
            $database->select('select 1');
        } catch (Throwable) {
            return ProblemDetails::response(503, 'O banco de dados não está acessível.', [
                'checks' => ['database' => 'fail'],
            ]);
        }

        return new JsonResponse([
            'status' => 'ok',
            'checks' => ['database' => 'ok'],
        ]);
    }
}
