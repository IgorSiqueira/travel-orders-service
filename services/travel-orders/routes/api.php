<?php

use App\Http\Controllers\SearchDestinationsController;
use Illuminate\Support\Facades\Route;

/*
| Rotas da API versionada, servidas sob o prefixo /api/v1.
*/

Route::get('/destinations', SearchDestinationsController::class);
