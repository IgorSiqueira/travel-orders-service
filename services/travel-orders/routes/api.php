<?php

use App\Http\Controllers\ApproveTravelOrderController;
use App\Http\Controllers\CancelTravelOrderController;
use App\Http\Controllers\EditTravelOrderController;
use App\Http\Controllers\ListTravelOrdersController;
use App\Http\Controllers\RequestTravelOrderController;
use App\Http\Controllers\SearchDestinationsController;
use App\Http\Controllers\ShowTravelOrderController;
use Illuminate\Support\Facades\Route;

/*
| Rotas da API versionada, servidas sob o prefixo /api/v1.
*/

Route::get('/destinations', SearchDestinationsController::class);

Route::get('/travel-orders', ListTravelOrdersController::class);
Route::post('/travel-orders', RequestTravelOrderController::class);
// Identificador que não é UUID não chega ao controller: responde 404, como um pedido inexistente.
Route::get('/travel-orders/{id}', ShowTravelOrderController::class)->whereUuid('id')->name('travel-orders.show');
Route::patch('/travel-orders/{id}', EditTravelOrderController::class)->whereUuid('id');

// Decisão do Administrador sobre um pedido Solicitado.
Route::post('/travel-orders/{id}/approve', ApproveTravelOrderController::class)->whereUuid('id');
Route::post('/travel-orders/{id}/cancel', CancelTravelOrderController::class)->whereUuid('id');
