<?php

use App\Http\Controllers\Api\DocumentController;
use App\Http\Controllers\Api\IssueController;
use App\Http\Controllers\Api\MeController;
use App\Http\Controllers\Api\ProjectController;
use App\Http\Controllers\Api\TaskController;
use App\Http\Controllers\Api\TimeController;
use Illuminate\Support\Facades\Route;

// ----------------------------------------------------------------------------------------
// REST api for agents and scripts, with a personal access token (settings/api-tokens).
// api.access refuses a web session and a token whose owner may no longer use the api,
// and a write method with a read-only token. The mcp server (routes/ai.php) runs the
// same controller actions. Every change here updates docs/API.md and its test.
// ----------------------------------------------------------------------------------------

Route::prefix('v1')->middleware(['auth:sanctum', 'api.access', 'throttle:120,1,api'])->name('api.')->group(function () {
    Route::get('me', [MeController::class, 'show'])->name('me');

    Route::get('projects/{project}', [ProjectController::class, 'show'])->name('projects.show');

    Route::get('tasks', [TaskController::class, 'index'])->name('tasks.index');
    Route::post('tasks', [TaskController::class, 'store'])->name('tasks.store');
    Route::get('tasks/{ref}', [TaskController::class, 'show'])->name('tasks.show');
    Route::patch('tasks/{ref}', [TaskController::class, 'update'])->name('tasks.update');
    Route::post('tasks/{ref}/time', [TaskController::class, 'storeTime'])->name('tasks.time.store');

    Route::get('time', [TimeController::class, 'index'])->name('time.index');

    Route::get('issues', [IssueController::class, 'index'])->name('issues.index');
    Route::get('issues/{ref}', [IssueController::class, 'show'])->name('issues.show');
    Route::patch('issues/{ref}', [IssueController::class, 'update'])->name('issues.update');
    Route::post('issues/{ref}/notes', [IssueController::class, 'storeNote'])->name('issues.notes.store');

    Route::get('documents', [DocumentController::class, 'index'])->name('documents.index');
    Route::get('documents/{document}', [DocumentController::class, 'show'])->name('documents.show');
});
