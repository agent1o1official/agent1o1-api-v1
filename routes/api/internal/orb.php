<?php

declare(strict_types=1);

use App\Http\Controllers\Api\Internal\V1\Orb\MessageController;
use App\Http\Controllers\Api\Internal\V1\Orb\ThreadController;
use App\Http\Controllers\Api\Internal\V1\Orb\ThreadMessageController;
use Illuminate\Support\Facades\Route;

Route::prefix('workspaces/{workspace}/orb')->whereUuid('workspace')->middleware(['auth:api', 'workspace.member'])->as('orb.')->group(function (): void {
    Route::post('messages', [MessageController::class, 'store'])->middleware('throttle:60,1')->name('messages.store');
    Route::get('threads', [ThreadController::class, 'index'])->name('threads.index');
    Route::post('threads', [ThreadController::class, 'store'])->name('threads.store');
    Route::patch('threads/{thread}', [ThreadController::class, 'update'])->whereUuid('thread')->name('threads.update');
    Route::delete('threads/{thread}', [ThreadController::class, 'destroy'])->whereUuid('thread')->name('threads.destroy');
    Route::get('threads/{thread}/messages', [ThreadMessageController::class, 'index'])->whereUuid('thread')->name('threads.messages');
});
