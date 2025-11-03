<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/servers', [App\Http\Controllers\ServerController::class, 'index']);
        Route::post('/servers', [App\Http\Controllers\ServerController::class, 'store']);
        Route::get('/servers/{server}/channels', [App\Http\Controllers\ChannelController::class, 'index']);
        Route::post('/channels', [App\Http\Controllers\ChannelController::class, 'store']);
        Route::post('/messages', [App\Http\Controllers\MessageController::class, 'store']);
    });

});
