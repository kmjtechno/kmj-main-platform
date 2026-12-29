<?php

use App\Http\Controllers\WorkforceAttendanceController;
use Illuminate\Support\Facades\Route;

Route::middleware(['password.confirm', 'throttle:30,1'])->group(function () {
    Route::get('staff/workforce', [WorkforceAttendanceController::class, 'personal'])->name('staff.workforce');
    Route::post('staff/workforce/check-in', [WorkforceAttendanceController::class, 'checkIn'])->name('staff.workforce.check-in');
    Route::post('staff/workforce/check-out', [WorkforceAttendanceController::class, 'checkOut'])->name('staff.workforce.check-out');
    Route::post('staff/workforce/leave', [WorkforceAttendanceController::class, 'requestLeave'])->name('staff.workforce.leave');
    Route::post('staff/workforce/leave/{leave}/cancel', [WorkforceAttendanceController::class, 'cancelLeave'])->whereNumber('leave')->name('staff.workforce.leave.cancel');
    Route::get('operator/staff/workforce', [WorkforceAttendanceController::class, 'queue'])->name('operator.staff.workforce');
    Route::post('operator/staff/workforce/leave/{leave}/review', [WorkforceAttendanceController::class, 'reviewLeave'])->whereNumber('leave')->name('operator.staff.workforce.review');
});
