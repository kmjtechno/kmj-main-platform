<?php

use App\Http\Controllers\ModelFabricAudioController;
use App\Http\Middleware\AuthenticateModelFabricToken;
use Illuminate\Support\Facades\Route;

// Unified ModelFabric OpenAI-compatible audio transcription endpoint using the same single Bearer token.
Route::middleware(['throttle:120,1', AuthenticateModelFabricToken::class])
    ->prefix('modelfabric/v1')
    ->name('modelfabric.api.')
    ->group(function (): void {
        Route::post('audio/transcriptions', [ModelFabricAudioController::class, 'transcribe'])
            ->name('audio.transcriptions');
    });
