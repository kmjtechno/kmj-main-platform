<?php

use App\Http\Controllers\ModelFabricApiController;
use App\Http\Controllers\ModelFabricDeviceCredentialController;
use App\Http\Controllers\ModelFabricDeviceNativeDispatchController;
use App\Http\Middleware\AuthenticateModelFabricToken;
use Illuminate\Support\Facades\Route;

// Separate machine credential exchange; disabled unless explicitly enrolled.
Route::post('modelfabric/v1/device-credential', [ModelFabricDeviceCredentialController::class, 'exchange'])
    ->middleware('throttle:15,1,modelfabric-device-exchange')
    ->name('modelfabric.api.device-credential');

// One exact, separately enrolled owner-reviewed native device pilot.
Route::post('modelfabric/v1/device-chat/completions', [ModelFabricDeviceNativeDispatchController::class, 'complete'])
    ->middleware('throttle:10,1,modelfabric-native-device-pilot')
    ->name('modelfabric.api.device-pilot');

// OpenAI-compatible, bearer-token endpoint. IP throttle first so bad tokens cannot be brute forced.
Route::middleware(['throttle:120,1', AuthenticateModelFabricToken::class])
    ->prefix('modelfabric/v1')
    ->name('modelfabric.api.')
    ->group(function (): void {
        Route::get('models', [ModelFabricApiController::class, 'models'])->name('models');
        Route::post('chat/completions', [ModelFabricApiController::class, 'chat'])->name('chat');
    });
