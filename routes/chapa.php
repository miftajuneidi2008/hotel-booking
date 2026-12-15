<?php

use App\Http\Controllers\OnlinePaymentController;
use Illuminate\Support\Facades\Route;

// Online payment (Chapa) for guests who booked on the website. Bookings made at the desk, by phone or by an
// agent are paid with the staff payment forms instead (routes/payments.php).

// The guest presses "Pay online" on their booking page.
Route::middleware(['auth', 'throttle:10,1'])
    ->post('/my-bookings/{booking}/pay', [OnlinePaymentController::class, 'start'])
    ->name('my-bookings.pay');

// Chapa sends the guest's browser back here. Not behind "auth" on purpose: the payment is verified with
// Chapa first, and the guest is then sent to their booking page (which does need a login).
Route::get('/chapa/return/{txRef}', [OnlinePaymentController::class, 'return'])
    ->middleware('throttle:chapa-return')
    ->name('chapa.return');

// Called by Chapa itself. Both URLs are exempt from CSRF in bootstrap/app.php (Chapa has no session or token).
Route::match(['get', 'post'], '/chapa/callback', [OnlinePaymentController::class, 'callback'])
    ->middleware('throttle:chapa-hook')
    ->name('chapa.callback');
Route::post('/chapa/webhook', [OnlinePaymentController::class, 'webhook'])
    ->middleware('throttle:chapa-hook')
    ->name('chapa.webhook');
