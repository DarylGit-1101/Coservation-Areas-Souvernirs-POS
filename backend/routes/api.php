<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DeviceController;
use App\Http\Controllers\Api\PosBootstrapController;
use App\Http\Controllers\Api\SaleSyncController;
use App\Http\Controllers\Api\ScannerController;
use App\Http\Controllers\Api\ShiftSyncController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::post('/auth/login', [AuthController::class, 'login']);

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/user', fn (Request $request) => $request->user());
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::post('/auth/pin-switch', [AuthController::class, 'pinSwitch']);
    Route::post('/auth/verify-pin', [AuthController::class, 'verifyPin']);

    Route::get('/devices', [DeviceController::class, 'index']);
    Route::post('/devices', [DeviceController::class, 'store']);
    Route::get('/devices/{device}/active-shift', [DeviceController::class, 'activeShift']);

    Route::get('/pos/bootstrap', PosBootstrapController::class);

    Route::post('/sync/shifts', ShiftSyncController::class);
    Route::post('/sync/sales', SaleSyncController::class);

    Route::post('/scanner/scan', [ScannerController::class, 'scan']);
});
