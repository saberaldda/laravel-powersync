<?php

use Illuminate\Support\Facades\Route;
use Saberaldda\LaravelPowerSync\Http\Controllers\KeysController;
use Saberaldda\LaravelPowerSync\Http\Controllers\TokenController;
use Saberaldda\LaravelPowerSync\Http\Controllers\UploadController;

$prefix = config('powersync.route_prefix', 'api/powersync');

/*
 * Public — the PowerSync service polls /keys to verify client JWTs.
 * Must be reachable without credentials.
 */
Route::get($prefix.'/keys', [KeysController::class, 'keys'])
    ->middleware(config('powersync.keys_middleware', ['api']))
    ->name('powersync.keys');

/*
 * Protected — authenticated mobile clients only.
 */
Route::middleware(config('powersync.route_middleware', ['api', 'auth:sanctum']))
    ->group(function () use ($prefix) {
        Route::post($prefix.'/token',  [TokenController::class,  'token'])->name('powersync.token');
        Route::post($prefix.'/upload', [UploadController::class, 'upload'])->name('powersync.upload');
    });
