<?php

use App\Http\Controllers\SupportCaseController;
use Illuminate\Support\Facades\Route;

Route::middleware(['password.confirm', 'throttle:30,1'])->group(function (): void {
    Route::get('customer/support-cases/{caseId?}', [SupportCaseController::class, 'index'])->name('support.buyer.index');
    Route::get('customer/orders/{orderId}/support-cases', [SupportCaseController::class, 'openForm'])->name('support.buyer.open-form');
    Route::post('customer/orders/{orderId}/support-cases', [SupportCaseController::class, 'open'])->name('support.buyer.open');
    Route::get('staff/support-cases/{caseId?}', [SupportCaseController::class, 'index'])->name('support.staff.index');
    Route::post('staff/support-cases/{caseId}/transition', [SupportCaseController::class, 'transition'])->name('support.staff.transition');
    Route::get('operator/support-cases/{caseId?}', [SupportCaseController::class, 'index'])->name('support.owner.index');
    Route::post('operator/support-cases/{caseId}/assign', [SupportCaseController::class, 'assign'])->name('support.owner.assign');
    Route::post('operator/support-cases/{caseId}/transition', [SupportCaseController::class, 'transition'])->name('support.owner.transition');
});
