<?php

declare(strict_types=1);

use App\Http\Controllers\ProductMailOutboxController;
use Illuminate\Support\Facades\Route;

// Internal product services only; HMAC bound to the exact body and route.
// Disabled by default; does not accept browser/user identities or arbitrary emails.
Route::post('kmj-mail/v1/outbox/submit', ProductMailOutboxController::class)
    ->middleware('throttle:30,1,kmj-mail-product-service')
    ->name('kmj-mail.product-outbox-submit');
