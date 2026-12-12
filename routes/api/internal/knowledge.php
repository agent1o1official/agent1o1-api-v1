<?php

declare(strict_types=1);

use App\Http\Controllers\Api\Internal\V1\Knowledge\KnowledgeChunkController;
use App\Http\Controllers\Api\Internal\V1\Knowledge\KnowledgeCollectionController;
use App\Http\Controllers\Api\Internal\V1\Knowledge\KnowledgeDocumentController;
use App\Http\Controllers\Api\Internal\V1\Knowledge\KnowledgeSearchController;
use Illuminate\Support\Facades\Route;

Route::prefix('workspaces/{workspace}/knowledge-base')->whereUuid('workspace')->middleware(['auth:api', 'workspace.member'])->as('knowledge-base.')->group(function (): void {
    Route::get('/', [KnowledgeChunkController::class, 'index'])->name('index');
    Route::post('/', [KnowledgeChunkController::class, 'store'])->name('store');
    Route::post('search', KnowledgeSearchController::class)->middleware('throttle:30,1')->name('search');
    Route::get('document', [KnowledgeDocumentController::class, 'show'])->name('document');
    Route::delete('document', [KnowledgeDocumentController::class, 'destroy'])->name('document.destroy');
    Route::get('collections', [KnowledgeCollectionController::class, 'index'])->name('collections.index');
    Route::delete('collections/{collection}', [KnowledgeCollectionController::class, 'destroy'])->name('collections.destroy');
    Route::delete('{documentEmbedding}', [KnowledgeChunkController::class, 'destroy'])->whereUuid('documentEmbedding')->name('destroy');
});
