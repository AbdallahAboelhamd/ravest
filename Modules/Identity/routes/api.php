<?php

use Illuminate\Support\Facades\Route;
use Modules\Identity\Controllers\AddressController;
use Modules\Identity\Controllers\AuthController;
use Modules\Identity\Controllers\DeviceController;
use Modules\Identity\Controllers\OtpController;
use Modules\Identity\Controllers\PasswordController;

Route::prefix('auth')->group(function (): void {
    Route::post('otp/send', [OtpController::class, 'send'])
        ->middleware('throttle:otp-send');
    Route::post('register', [AuthController::class, 'register'])
        ->middleware(['throttle:60,1', 'throttle:otp-send']);
    Route::post('register/confirm', [AuthController::class, 'confirmRegistration'])
        ->middleware('throttle:60,1');
    Route::post('login', [AuthController::class, 'login'])
        ->middleware('throttle:login');
    Route::post('password/forgot', [PasswordController::class, 'forgot'])
        ->middleware('throttle:otp-send')->name('password.forgot');
    Route::post('password/verify', [PasswordController::class, 'verify'])
        ->middleware('throttle:60,1')->name('password.verify');
    Route::post('password/reset', [PasswordController::class, 'reset'])
        ->middleware('throttle:60,1');

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::post('logout', [AuthController::class, 'logout']);
        Route::post('refresh', [AuthController::class, 'refresh']);
        Route::get('me', [AuthController::class, 'me']);
        Route::patch('me', [AuthController::class, 'updateMe']);
        Route::post('email/verify', [AuthController::class, 'verifyEmail'])->name('auth.email.verify');
        Route::post('email/change', [AuthController::class, 'requestEmailChange'])
            ->middleware('throttle:otp-send')->name('auth.email.change');
        Route::post('email/change/confirm', [AuthController::class, 'confirmEmailChange'])
            ->middleware('throttle:60,1')->name('auth.email.change.confirm');
        Route::put('password', [AuthController::class, 'updatePassword'])->name('auth.password.update');
        Route::post('devices', [DeviceController::class, 'store'])
            ->middleware('throttle:60,1');
        Route::delete('devices/{device}', [DeviceController::class, 'destroy']);
    });
});

Route::middleware(['auth:sanctum', 'throttle:60,1'])->prefix('addresses')->group(function (): void {
    Route::get('/', [AddressController::class, 'index']);
    Route::post('/', [AddressController::class, 'store']);
    Route::patch('{address}', [AddressController::class, 'update']);
    Route::delete('{address}', [AddressController::class, 'destroy']);
});
