<?php

use App\Http\Controllers\Api\DeviceCommandController;
use App\Http\Controllers\Api\LoggerIngestController;
use Illuminate\Support\Facades\Route;

Route::prefix('ingest')->group(function () {
    Route::post('/telemetry', [LoggerIngestController::class, 'telemetry']);
    Route::post('/irrigation', [LoggerIngestController::class, 'irrigation']);
    Route::post('/status', [LoggerIngestController::class, 'status']);
});

Route::prefix('commands')->group(function () {
    Route::get('/pending', [DeviceCommandController::class, 'pending']);
    Route::post('/{id}/ack', [DeviceCommandController::class, 'ack'])->whereNumber('id');
});
