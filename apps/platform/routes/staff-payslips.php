<?php

use App\Http\Controllers\StaffPayslipController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'password.confirm', 'throttle:30,1'])->group(function (): void {
    Route::post('operator/payroll/statements', [StaffPayslipController::class, 'create'])->name('operator.payroll.create');
    Route::post('operator/payroll/statements/{statement}/publish', [StaffPayslipController::class, 'publish'])
        ->whereNumber('statement')->name('operator.payroll.publish');
    Route::get('staff/payslips', [StaffPayslipController::class, 'index'])->name('staff.payslips.index');
    Route::get('staff/payslips/{statement}', [StaffPayslipController::class, 'show'])
        ->whereNumber('statement')->name('staff.payslips.show');
    Route::get('staff/payslips/{statement}/download', [StaffPayslipController::class, 'download'])
        ->whereNumber('statement')->name('staff.payslips.download');
});
