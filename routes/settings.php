<?php

use App\Http\Controllers\OAuthController;
use App\Http\Controllers\Settings\ApiTokenController;
use App\Http\Controllers\Settings\PasskeyController;
use App\Http\Controllers\Settings\PasswordController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use App\Http\Controllers\Settings\TelegramController;
use App\Http\Controllers\Settings\TwoFactorController;
use App\Support\Telegram;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::middleware('auth')->group(function () {
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::post('settings/profile', [ProfileController::class, 'update'])->name('profile.update');

    Route::put('settings/password', [PasswordController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::get('settings/security', [SecurityController::class, 'edit'])->name('security.edit');

    // the second factor: an authenticator app, a code by email, the recovery codes
    Route::middleware('throttle:20,1,two-factor.settings')->group(function () {
        Route::post('settings/two-factor/totp', [TwoFactorController::class, 'storeTotp'])->name('two-factor.totp.store');
        Route::post('settings/two-factor/totp/confirm', [TwoFactorController::class, 'confirmTotp'])->name('two-factor.totp.confirm');
        Route::delete('settings/two-factor/totp', [TwoFactorController::class, 'destroyTotp'])->name('two-factor.totp.destroy');
        Route::post('settings/two-factor/email', [TwoFactorController::class, 'storeEmail'])->name('two-factor.email.store');
        Route::delete('settings/two-factor/email', [TwoFactorController::class, 'destroyEmail'])->name('two-factor.email.destroy');
        Route::post('settings/two-factor/recovery-codes/show', [TwoFactorController::class, 'showRecoveryCodes'])->name('two-factor.recovery.show');
        Route::post('settings/two-factor/recovery-codes', [TwoFactorController::class, 'storeRecoveryCodes'])->name('two-factor.recovery.store');
        // passkeys and security keys (webauthn): options and store answer json for the browser client
        Route::get('settings/passkeys/options', [PasskeyController::class, 'options'])->name('passkeys.options');
        Route::post('settings/passkeys', [PasskeyController::class, 'store'])->name('passkeys.store');
        Route::delete('settings/passkeys/{id}', [PasskeyController::class, 'destroy'])->whereNumber('id')->name('passkeys.destroy');
    });

    // the google callback is the login one in routes/auth.php (OAuthController)
    Route::get('settings/google/link', [OAuthController::class, 'linkGoogle'])->name('google.link');
    Route::delete('settings/google', [OAuthController::class, 'unlinkGoogle'])->name('google.unlink');
    Route::get('settings/appearance', fn () => Inertia::render('settings/appearance'))->name('appearance.edit');
    // the kinds are saved through PATCH dashboard/preferences (keys muted_notifications, telegram_notifications)
    Route::get('settings/notifications', fn (Request $request) => Inertia::render('settings/notifications', [
        'telegram' => Telegram::enabled() ? [
            'bot' => config('services.telegram.bot_username'),
            'connected' => $request->user()->telegram_chat_id !== null,
        ] : null,
    ]))->name('notification-settings.edit');
    Route::get('settings/telegram/connect', [TelegramController::class, 'connect'])->middleware('throttle:10,1,telegram.connect')->name('telegram.connect');
    Route::delete('settings/telegram', [TelegramController::class, 'destroy'])->name('telegram.destroy');
    // the links are saved through PATCH dashboard/preferences (key sidebar)
    Route::get('settings/sidebar', fn () => Inertia::render('settings/sidebar'))->name('sidebar-settings.edit');

    // personal access tokens for the rest api and the mcp server (api.use, checked in the controller)
    Route::get('settings/api-tokens', [ApiTokenController::class, 'index'])->name('api-tokens.index');
    Route::post('settings/api-tokens', [ApiTokenController::class, 'store'])->middleware('throttle:20,1,api-tokens.store')->name('api-tokens.store');
    Route::get('settings/api-tokens/skill', [ApiTokenController::class, 'skill'])->name('api-tokens.skill');
    Route::delete('settings/api-tokens/{token}', [ApiTokenController::class, 'destroy'])->whereNumber('token')->name('api-tokens.destroy');
});
