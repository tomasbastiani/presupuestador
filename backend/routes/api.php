<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CompanyController;
use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\UserController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/health', fn () => ['status' => 'ok', 'time' => now()->toIso8601String()]);

    Route::post('/auth/register', [AuthController::class, 'register']);
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1');

    Route::middleware(['auth:sanctum', 'company'])->group(function () {
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::get('/auth/me', [AuthController::class, 'me']);

        Route::get('/company/logo', [CompanyController::class, 'logo']);
        Route::apiResource('customers', CustomerController::class);

        Route::middleware('role:owner')->group(function () {
            Route::get('/company', [CompanyController::class, 'show']);
            Route::match(['put', 'post'], '/company', [CompanyController::class, 'update']);
            Route::apiResource('users', UserController::class);
        });
    });
});
