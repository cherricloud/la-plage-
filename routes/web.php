<?php

use App\Http\Controllers\Web\BookingPageController as B;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect('/book'));
Route::get('/book', [B::class, 'search'])->name('book');
Route::get('/stays/{slug}', [B::class, 'stayPage'])->name('stay');
Route::get('/roomdetails', [B::class, 'legacyRoom']);
Route::get('/stays/{slug}/book/{plan}', [B::class, 'guestForm'])->name('book.guest');
Route::post('/stays/{slug}/book/{plan}', [B::class, 'hold'])->middleware('throttle:10,1')->name('book.hold');
Route::get('/booking/{code}/pay', [B::class, 'pay'])->name('book.pay');
Route::get('/booking/{code}', [B::class, 'done'])->name('book.done');

Route::get('/setup', [\App\Http\Controllers\Web\SetupController::class, 'show']);
Route::post('/setup', [\App\Http\Controllers\Web\SetupController::class, 'store'])->middleware('throttle:5,1');
