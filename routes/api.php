<?php

use App\Http\Controllers\InternalController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;

/*
|--------------------------------------------------------------------------
| Auth service API routes
|--------------------------------------------------------------------------
|
| Public: /register, /login, /refresh
| Protected (require access token via Authorization: Bearer ...): /me, /logout, /ping
| Internal (для gateway): /internal/validate
|
*/
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login',    [AuthController::class, 'login']);
Route::post('/refresh',  [AuthController::class, 'refresh']);

// Protected — jwt middleware
Route::middleware(['jwt'])->group(function () {
    Route::get('/me',    [AuthController::class, 'me']);
    Route::post('/logout',[AuthController::class, 'logout']);
    Route::get('/ping',  fn() => response()->json(['message' => 'pong from auth', 'code' => 200]));
    Route::get('/servers', fn() => response()->json([])); // Заглушка для серверов
    Route::get('/channels', fn() => response()->json([])); // Заглушка для каналов
});
Route::post('/internal/validate', [AuthController::class, 'internalValidate'])
    ->middleware('client.token');

// Public profile
Route::get('/profile/{id}', function ($id) {
    $user = \App\Models\User::find($id);
    if (!$user) {
        return response()->json(['message' => 'Пользователь не найден'], 404);
    }
    return response()->json($user);
})->where('id', '[0-9]+');
