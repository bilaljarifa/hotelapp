<?php

use App\Http\Controllers\ReceptionController;
use App\Http\Controllers\DrawerController;
use App\Http\Controllers\ManagerReportController;
use App\Http\Controllers\PublicBookingController;
use App\Http\Controllers\HousekeepingController;
use App\Http\Controllers\GuestController;
use App\Http\Controllers\HandoverController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\FolioController;
use App\Http\Controllers\CollectionsController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\ReservationController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

Route::get('/v1/health', fn () => response()
    ->json(['service' => 'HotelFlow', 'status' => 'ok'])
    ->header('Cache-Control', 'no-store'))
    ->withoutMiddleware(EnsureFrontendRequestsAreStateful::class);

Route::get('/v1/me', fn (Request $request) => response()
    ->json($request->user()->staffProfile())
    ->header('Cache-Control', 'private, no-store'))
    ->middleware('auth:sanctum');

Route::middleware('auth:sanctum')->prefix('v1')->group(function () {
    Route::get('drawer', [DrawerController::class, 'index']);
    Route::post('drawer', [DrawerController::class, 'store']);
    Route::get('reports', ManagerReportController::class);
    Route::get('housekeeping/staff', [HousekeepingController::class, 'staff']);
    Route::patch('rooms/{id}/assignment', [HousekeepingController::class, 'update'])->whereNumber('id');
    Route::patch('reservations/{id}/move', [ReservationController::class, 'move'])->whereNumber('id');
    Route::get('desk', [ReceptionController::class, 'desk']);
    Route::get('handovers', [HandoverController::class, 'index']);
    Route::post('handovers', [HandoverController::class, 'store']);
    Route::patch('handovers/{id}/handle', [HandoverController::class, 'handle'])->whereNumber('id');
    Route::get('team', [TeamController::class, 'index']);
    Route::post('team', [TeamController::class, 'store']);
    Route::patch('team/{id}', [TeamController::class, 'update'])->whereNumber('id');
    Route::get('collections', CollectionsController::class);
    Route::get('receipts/{id}/print', [CollectionsController::class, 'receipt'])->whereNumber('id');
    Route::get('invoices', [InvoiceController::class, 'index']);
    Route::get('guests', [ReceptionController::class, 'guests']);
    Route::post('guests', [ReceptionController::class, 'register']);
    Route::get('availability', [ReservationController::class, 'available']);
    Route::get('reservations/calendar', [ReservationController::class, 'calendar']);
    Route::get('reservations', [ReservationController::class, 'index']);
    Route::post('reservations', [ReservationController::class, 'store']);
    Route::patch('reservations/{id}/extend', [ReservationController::class, 'extend'])->whereNumber('id');
    Route::patch('reservations/{id}/key', [ReservationController::class, 'key'])->whereNumber('id');
    Route::delete('reservations/{id}', [ReservationController::class, 'transition'])->defaults('target', 'cancelled')->whereNumber('id');
    foreach (['check-in' => 'checked_in', 'check-out' => 'checked_out', 'no-show' => 'no_show'] as $action => $target) {
        Route::post("reservations/{id}/$action", [ReservationController::class, 'transition'])->defaults('target', $target)->whereNumber('id');
    }
    Route::get('rooms', [ReceptionController::class, 'roomBoard']);
    Route::patch('rooms/{id}/status', [ReceptionController::class, 'setRoomStatus'])->whereNumber('id');
    Route::patch('guests/{id}/blacklist', [GuestController::class, 'blacklist'])->whereNumber('id');
    Route::get('guests/{id}/history', [GuestController::class, 'history'])->whereNumber('id');
    Route::get('reservations/{id}/folio', [FolioController::class, 'show'])->whereNumber('id');
    Route::post('reservations/{id}/folio/charges', [FolioController::class, 'charge'])->whereNumber('id');
    Route::post('reservations/{id}/folio/deposits', [FolioController::class, 'deposit'])->whereNumber('id');
    Route::get('reservations/{id}/invoice', [InvoiceController::class, 'show'])->whereNumber('id');
    Route::patch('invoices/{id}/pay', [InvoiceController::class, 'pay'])->whereNumber('id');
});

Route::get('v1/public/availability', [PublicBookingController::class, 'search'])->middleware('throttle:60,1');
Route::post('v1/public/bookings', [PublicBookingController::class, 'store'])->middleware('throttle:12,1');
