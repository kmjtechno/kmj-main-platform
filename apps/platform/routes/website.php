<?php

use App\Http\Controllers\OwnerWebsiteController;
use App\Http\Controllers\SalesEnquiryController;
use Illuminate\Support\Facades\Route;

Route::get('team', [OwnerWebsiteController::class, 'team'])->name('team');
Route::get('team-photo/{asset}', [OwnerWebsiteController::class, 'showPhoto'])->name('team.photo');

Route::middleware(['auth', 'verified', 'password.confirm'])
    ->prefix('operator/website')
    ->name('operator.website.')
    ->group(function (): void {
        Route::get('/', [OwnerWebsiteController::class, 'index'])->name('index');
        Route::put('site', [OwnerWebsiteController::class, 'updateSite'])->middleware('throttle:30,1')->name('site');
        Route::put('team', [OwnerWebsiteController::class, 'updateTeam'])->middleware('throttle:30,1')->name('team');
        Route::post('team/photo', [OwnerWebsiteController::class, 'uploadPhoto'])->middleware('throttle:20,1')->name('photo');
    });

Route::get('digital-services', [SalesEnquiryController::class, 'services'])->name('digital.services');
Route::get('contact-sales', [SalesEnquiryController::class, 'create'])->name('sales.create');
Route::post('contact-sales', [SalesEnquiryController::class, 'store'])
    ->middleware('throttle:6,10,sales-intake')->name('sales.store');

Route::middleware(['auth', 'verified', 'password.confirm'])
    ->prefix('operator/sales')
    ->group(function (): void {
        Route::get('/', [SalesEnquiryController::class, 'index'])->name('sales.index');
        Route::put('{id}', [SalesEnquiryController::class, 'update'])
            ->whereUuid('id')->middleware('throttle:60,1,sales-owner')->name('sales.update');
    });
