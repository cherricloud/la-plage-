<?php

use App\Http\Controllers\Api\Admin\CalendarController;
use App\Http\Controllers\Api\Admin\HousekeepingController;
use App\Http\Controllers\Api\Admin\InvoiceController;
use App\Http\Controllers\Api\Admin\ReservationController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\Public\BookingEngineController;
use App\Http\Controllers\Api\Public\CashfreeController;
use App\Http\Controllers\Api\Public\PaymentController;
use App\Models\Payment;
use App\Models\Property;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Public booking engine for laplage.in
Route::prefix('v2/public')->middleware('throttle:60,1')->group(function () {
    Route::get('search', [BookingEngineController::class, 'search']);
    Route::post('properties/{slug}/hold', [BookingEngineController::class, 'hold'])->middleware('throttle:10,1');
    Route::post('reservations/{code}/razorpay-order', [PaymentController::class, 'order'])->middleware('throttle:10,1');
    Route::post('reservations/{code}/razorpay-verify', [PaymentController::class, 'verify'])->middleware('throttle:10,1');
    // Cashfree: order gives the payment_session_id for Cashfree's JS checkout; verify asks Cashfree whether it was paid
    Route::post('reservations/{code}/cashfree-order', [CashfreeController::class, 'order'])->middleware('throttle:10,1');
    Route::post('reservations/{code}/cashfree-verify', [CashfreeController::class, 'verify'])->middleware('throttle:20,1');
});

Route::post('v2/webhooks/razorpay', [PaymentController::class, 'webhook']);
Route::post('v2/webhooks/cashfree', [CashfreeController::class, 'webhook']);

// Staff app: one login, every property the user has a role at
Route::prefix('v2')->group(function () {
    Route::post('auth/login', [AuthController::class, 'login']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('auth/me', [AuthController::class, 'me']);
        Route::post('auth/logout', [AuthController::class, 'logout']);

        Route::prefix('properties/{property}')->group(function () {
            Route::get('reservations', [ReservationController::class, 'index'])->middleware('property:view');
            Route::get('today', [ReservationController::class, 'today'])->middleware('property:view');
            Route::get('reservations/{reservation}', [ReservationController::class, 'show'])->middleware('property:view');
            Route::post('reservations', [ReservationController::class, 'store'])->middleware('property:reservations');
            Route::post('reservations/{reservation}/cancel', [ReservationController::class, 'cancel'])->middleware('property:reservations');
            Route::post('reservations/{reservation}/check-in', [ReservationController::class, 'checkIn'])->middleware('property:front_desk');
            Route::post('reservations/{reservation}/check-out', [ReservationController::class, 'checkOut'])->middleware('property:front_desk');
            Route::post('reservations/{reservation}/charges', [ReservationController::class, 'addCharge'])->middleware('property:front_desk');
            Route::post('reservations/{reservation}/payments', [ReservationController::class, 'addPayment'])->middleware('property:payments');
            Route::post('payments/{payment}/refund', function (Request $request, Property $property, Payment $payment) {
                abort_unless($payment->reservation->property_id == $property->id, 404);

                return $payment->refundOnline((float) $request->validate(['amount' => 'required|numeric|min:1'])['amount']);
            })->middleware('property:refunds');
            Route::post('reservations/{reservation}/invoices', [InvoiceController::class, 'store'])->middleware('property:invoices');

            Route::get('invoices/register', [InvoiceController::class, 'register'])->middleware('property:reports');
            Route::get('invoices/{invoice}', [InvoiceController::class, 'show'])->middleware('property:invoices');
            Route::post('invoices/{invoice}/credit-note', [InvoiceController::class, 'credit'])->middleware('property:refunds');

            Route::get('calendar', [CalendarController::class, 'show'])->middleware('property:view');
            Route::put('calendar', [CalendarController::class, 'update'])->middleware('property:rates');

            Route::get('housekeeping', [HousekeepingController::class, 'index'])->middleware('property:housekeeping');
            Route::patch('rooms/{room}', [HousekeepingController::class, 'update'])->middleware('property:housekeeping');
        });
    });
});
