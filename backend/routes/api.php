<?php

use App\Http\Controllers\AuthController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API routes (v1)
|--------------------------------------------------------------------------
|
| Cookie-stateful SPA authentication: the session is an opaque token in an
| httpOnly cookie, and its hash is the only thing the database knows.
|
*/

Route::prefix('v1')->name('api.v1.')->group(function () {
    Route::post('auth/login', [AuthController::class, 'login'])->name('auth.login');
    Route::get('me', [AuthController::class, 'me'])->name('me');
});
