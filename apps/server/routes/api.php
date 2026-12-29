<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SyncController;
use App\Http\Controllers\UserController;
use App\Http\Middleware\EnsureActiveUser;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::controller(AuthController::class)->prefix('auth')->group(function (): void {
        Route::post('login', 'login')->middleware('throttle:login');
        Route::post('refresh', 'refresh')->middleware('throttle:refresh');
    });

    Route::middleware(['auth:sanctum', EnsureActiveUser::class, 'throttle:api'])->group(function (): void {
        Route::controller(AuthController::class)->prefix('auth')->group(function (): void {
            Route::get('me', 'me');
            Route::put('password', 'password')->middleware('throttle:login');
            Route::post('logout', 'logout');
        });

        Route::controller(SyncController::class)->prefix('sync')->group(function (): void {
            Route::post('push', 'push');
            Route::get('pull', 'pull');
            Route::get('conflicts', 'conflicts');
            Route::delete('conflicts/{conflict}', 'dismiss')->whereUuid('conflict');
        });

        Route::apiResource('users', UserController::class)->whereUuid('user');
        Route::apiResource('roles', RoleController::class)->whereUuid('role');
    });
});
