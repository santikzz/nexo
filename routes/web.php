<?php

use App\Http\Controllers\DocumentController;
use App\Http\Controllers\GoogleCalendarController;
use App\Http\Controllers\LinkedInConnectionController;
use App\Http\Controllers\MetaConnectionController;
use App\Http\Controllers\TelegramWebhookController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// google calendar oauth callback: fixed path matching the redirect uri registered
// in the google console (outside the dashboard prefix), but still auth-only.
Route::get('auth/google/calendar/callback', [GoogleCalendarController::class, 'callback'])
    ->middleware(['auth'])
    ->name('calendar.google.callback');

// meta oauth callback: fixed path matching the redirect uri registered in the meta
// app. the controller checks admin.settings.
Route::get('auth/meta/callback', [MetaConnectionController::class, 'callback'])
    ->middleware(['auth'])
    ->name('marketing.meta.callback');

// linkedin oauth callback: fixed path matching the redirect uri registered in the
// linkedin app. the controller checks marketing.manage on the project it started from.
Route::get('auth/linkedin/callback', [LinkedInConnectionController::class, 'callback'])
    ->middleware(['auth'])
    ->name('marketing.linkedin.callback');

// public document share: read-only, no auth. gated by the document's is_public flag.
Route::get('share/{document}', [DocumentController::class, 'publicShow'])->name('documents.public');

// public, no auth: telegram calls the bot's webhook. the controller checks the secret
// header that telegram sends. no csrf token (bootstrap/app.php)
Route::post('telegram/webhook', TelegramWebhookController::class)
    ->middleware('throttle:120,1,telegram.webhook')
    ->name('telegram.webhook');

Route::get('/', function () {
    return redirect('/dashboard');
})->name('home');

Route::get('/privacy', function () {
    return Inertia::render('privacy', ['contact' => config('mail.from.address')]);
})->name('privacy');

Route::get('/tos', function () {
    return Inertia::render('tos', ['contact' => config('mail.from.address')]);
})->name('tos');

Route::get('/schema-form', function () {
    return Inertia::render('schema-form-example');
})->name('schema-form-example');

require __DIR__.'/auth.php';
require __DIR__.'/settings.php';
