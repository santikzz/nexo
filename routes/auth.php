<?php

use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\Auth\TwoFactorChallengeController;
use App\Http\Controllers\OAuthController;
use Illuminate\Support\Facades\Route;

// ----------------------------------------------------------------------------------------
// OAuth Routes
// ----------------------------------------------------------------------------------------
Route::get('/auth/google/redirect', [OAuthController::class, 'redirectToGoogleOAuth']);
Route::get('/auth/google/callback', [OAuthController::class, 'handleGoogleCallback']);

// ----------------------------------------------------------------------------------------
// Basic Authorization Routes
// ----------------------------------------------------------------------------------------
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');
    Route::get('/register', [RegisteredUserController::class, 'show'])->name('register');
    Route::post('/register', [RegisteredUserController::class, 'store']);

    Route::get('/forgot-password', [PasswordResetController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('password.update');

    // the second factor, after the password or google passed (TwoFactor::pending in the session)
    Route::get('/two-factor-challenge', [TwoFactorChallengeController::class, 'show'])->name('two-factor.challenge');
    Route::post('/two-factor-challenge', [TwoFactorChallengeController::class, 'verify'])
        ->middleware('throttle:20,1,two-factor.verify')
        ->name('two-factor.verify');
    Route::post('/two-factor-challenge/email', [TwoFactorChallengeController::class, 'sendEmail'])
        ->middleware('throttle:5,1,two-factor.email')
        ->name('two-factor.email');
    Route::get('/two-factor-challenge/passkey/options', [TwoFactorChallengeController::class, 'passkeyOptions'])
        ->middleware('throttle:20,1,two-factor.verify')
        ->name('two-factor.passkey.options');
    Route::post('/two-factor-challenge/passkey', [TwoFactorChallengeController::class, 'passkey'])
        ->middleware('throttle:20,1,two-factor.verify')
        ->name('two-factor.passkey');
});

Route::post('/logout', [LoginController::class, 'destroy'])->middleware('auth')->name('logout');

Route::get('/verify-email/{id}/{hash}', [EmailVerificationController::class, 'verify'])
    ->middleware('signed')
    ->name('verification.verify');
