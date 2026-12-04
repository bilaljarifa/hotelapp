<?php

use App\Http\Controllers\StaffSessionController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/api/v1/health');

Route::post('/api/v1/session', [StaffSessionController::class, 'store'])->middleware('throttle:10,1');
Route::delete('/api/v1/session', [StaffSessionController::class, 'destroy'])->middleware('auth:web');
