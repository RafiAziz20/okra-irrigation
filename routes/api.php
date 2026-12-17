<?php

use App\Http\Controllers\Api\LoggerIngestController;
use Illuminate\Support\Facades\Route;

Route::prefix('ingest')->group(function () {
    Route::post('/telemetry', [LoggerIngestController::class, 'telemetry']);
    Route::post('/irrigation', [LoggerIngestController::class, 'irrigation']);
    Route::post('/status', [LoggerIngestController::class, 'status']);
});