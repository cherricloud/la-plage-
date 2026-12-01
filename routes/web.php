<?php

use App\Http\Controllers\Web\BookingPageController as B;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Staff\AuthController as StaffAuth;
use App\Http\Controllers\Staff\StaffController as S;
use App\Http\Controllers\Staff\ChannelController as Ch;

Route::get('/', fn () => redirect('/book'));
Route::get('/book', [B::class, 'search'])->name('book');
Route::get('/stays/{slug}', [B::class, 'stayPage'])->name('stay');
Route::get('/roomdetails', [B::class, 'legacyRoom']);
Route::get('/stays/{slug}/book/{plan}', [B::class, 'guestForm'])->name('book.guest');
Route::post('/stays/{slug}/book/{plan}', [B::class, 'hold'])->middleware('throttle:10,1')->name('book.hold');
Route::get('/booking/{code}/pay', [B::class, 'pay'])->name('book.pay');
Route::get('/booking/{code}/return', [B::class, 'returned'])->name('book.return');
Route::get('/booking/{code}', [B::class, 'done'])->name('book.done');

// Calendar link the OTAs read (secret token in the URL, no login)
Route::get('/ical/{token}.ics', function (string $token, \App\Services\Ical\IcalSync $sync) {
    $feed = \App\Models\IcalFeed::where('export_token', $token)->with('roomType')->firstOrFail();

    return response($sync->export($feed), 200, ['Content-Type' => 'text/calendar; charset=utf-8', 'Cache-Control' => 'no-cache']);
})->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:120,1');

Route::get('/setup', [\App\Http\Controllers\Web\SetupController::class, 'show']);
Route::post('/setup', [\App\Http\Controllers\Web\SetupController::class, 'store'])->middleware('throttle:5,1');

// Staff screens (front desk, calendar, housekeeping, invoices): one login, every property the user has a role at

Route::get('/staff/login', [StaffAuth::class, 'show'])->name('login');
Route::post('/staff/login', [StaffAuth::class, 'login'])->middleware('throttle:8,1');
Route::post('/staff/logout', [StaffAuth::class, 'logout'])->name('logout');

Route::middleware('auth')->prefix('staff')->group(function () {
    Route::get('/', [S::class, 'home'])->name('staff.home');
    Route::get('settings', [\App\Http\Controllers\Staff\SettingsController::class, 'show'])->name('staff.settings');
    Route::post('settings', [\App\Http\Controllers\Staff\SettingsController::class, 'update'])->name('staff.settings.update');
    Route::post('settings/test-cashfree', [\App\Http\Controllers\Staff\SettingsController::class, 'testCashfree'])->middleware('throttle:10,1')->name('staff.settings.cashfree');
    Route::prefix('p/{property}')->group(function () {
        Route::get('/', [S::class, 'today'])->middleware('property:view')->name('staff.today');
        Route::get('reservations', [S::class, 'reservations'])->middleware('property:view')->name('staff.reservations');
        Route::get('reservations/new', [S::class, 'newReservation'])->middleware('property:reservations')->name('staff.new');
        Route::post('reservations', [S::class, 'storeReservation'])->middleware('property:reservations')->name('staff.store');
        Route::get('reservations/{reservation}', [S::class, 'showReservation'])->middleware('property:view')->name('staff.reservation');
        Route::post('reservations/{reservation}/{action}', [S::class, 'act'])->middleware('property:view')->name('staff.act');
        Route::post('payments/{payment}/refund', [S::class, 'refund'])->middleware('property:refunds')->name('staff.refund');
        Route::get('invoices/register.csv', [S::class, 'registerCsv'])->middleware('property:reports')->name('staff.register');
        Route::get('invoices/{invoice}', [S::class, 'invoice'])->middleware('property:invoices')->name('staff.invoice');
        Route::post('invoices/{invoice}/credit-note', [S::class, 'creditNote'])->middleware('property:refunds')->name('staff.credit');
        Route::get('calendar', [S::class, 'calendar'])->middleware('property:view')->name('staff.calendar');
        Route::post('calendar', [S::class, 'updateCalendar'])->middleware('property:rates')->name('staff.calendar.update');
        Route::get('housekeeping', [S::class, 'housekeeping'])->middleware('property:housekeeping')->name('staff.housekeeping');
        Route::post('rooms/{room}', [S::class, 'updateRoom'])->middleware('property:housekeeping')->name('staff.room');
        Route::get('channels', [Ch::class, 'show'])->middleware('property:channels')->name('staff.channels');
        Route::post('channels/connect', [Ch::class, 'connect'])->middleware('property:channels')->name('staff.channels.connect');
        Route::post('channels/mappings', [Ch::class, 'mappings'])->middleware('property:channels')->name('staff.channels.mappings');
        Route::post('channels/ical', [Ch::class, 'saveIcal'])->middleware('property:channels')->name('staff.ical.save');
        Route::post('channels/ical/sync', [Ch::class, 'syncIcal'])->middleware('property:channels')->name('staff.ical.sync');
        Route::post('channels/full-sync', [Ch::class, 'fullSync'])->middleware('property:channels')->name('staff.channels.sync');
    });
});
