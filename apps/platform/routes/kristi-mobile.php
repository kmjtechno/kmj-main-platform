<?php

declare(strict_types=1);

use App\Http\Controllers\KristiMobileControlController;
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
