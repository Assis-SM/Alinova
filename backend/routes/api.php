<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\MembershipController;
use App\Http\Controllers\MfaChallengeController;
use App\Http\Controllers\MfaController;
use App\Http\Controllers\SwitchTenantController;
use App\Http\Middleware\RequireMfa;
use App\Http\Middleware\ResolveTenant;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API routes (v1)
|--------------------------------------------------------------------------
|
| Cookie-stateful SPA authentication: the session is an opaque token in an
| httpOnly cookie, and its hash is the only thing the database knows.
|
| The ResolveTenant group is the authenticated surface. That middleware is the
| single place a request acquires a tenant context, so every route inside it
| runs with `app.tenant_id` / `app.user_id` set for the life of its
| transaction. Login is deliberately outside: there is no session yet.
|
*/

Route::prefix('v1')->name('api.v1.')->group(function () {
    Route::post('auth/login', [AuthController::class, 'login'])->name('auth.login');

    Route::middleware(ResolveTenant::class)->group(function () {
        // Exempt from the second factor by necessity: `/me` tells the client
        // who it is talking to (with a reduced payload when MFA is pending),
        // and the challenge must be reachable from an unsatisfied session.
        Route::get('me', [AuthController::class, 'me'])->name('me');

        Route::post('mfa/enrol', [MfaController::class, 'enrol'])->name('mfa.enrol');
        Route::post('mfa/confirm', [MfaController::class, 'confirm'])->name('mfa.confirm');
        Route::post('mfa/backup-codes/regenerate', [MfaController::class, 'regenerate'])
            ->name('mfa.backup-codes.regenerate');
        Route::post('mfa/challenge', MfaChallengeController::class)->name('mfa.challenge');

        // Everything privileged sits behind the second factor. A session that
        // has not solved it gets 409 mfa_required, never data.
        Route::middleware(RequireMfa::class)->group(function () {
            Route::get('memberships', [MembershipController::class, 'index'])
                ->name('memberships.index');

            Route::post('tenancy/switch', SwitchTenantController::class)
                ->name('tenancy.switch');
        });
    });
});
