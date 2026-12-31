<?php

declare(strict_types=1);

use App\Http\Controllers\KristiMobileControlController;
use App\Http\Controllers\OperatorKristiBridgeController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'password.confirm'])
    ->prefix('api/v1/owner/kristi')
    ->name('api.owner.kristi.')
    ->group(function (): void {
        Route::get('bootstrap', [KristiMobileControlController::class, 'bootstrap'])
            ->name('bootstrap');
        Route::post('evaluate', [KristiMobileControlController::class, 'evaluate'])
            ->name('evaluate');
    });

Route::middleware(['auth', 'verified', 'password.confirm'])
    ->prefix('operator/kristi/live')
    ->name('operator.kristi.live.')
    ->group(function (): void {
        Route::get('state', [OperatorKristiBridgeController::class, 'state'])
            ->name('state');
        Route::post('chat', [OperatorKristiBridgeController::class, 'chat'])
            ->name('chat');
        Route::post('approve', [OperatorKristiBridgeController::class, 'approve'])
            ->name('approve');
        Route::post('propose', [OperatorKristiBridgeController::class, 'propose'])
            ->name('propose');
        Route::post('action', [OperatorKristiBridgeController::class, 'action'])
            ->name('action');
    });
