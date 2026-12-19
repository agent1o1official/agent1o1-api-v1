<?php

declare(strict_types=1);

use App\Http\Controllers\Api\Internal\V1\Knowledge\KnowledgeChunkController;
use App\Http\Controllers\Api\Internal\V1\Knowledge\KnowledgeCollectionController;
use App\Http\Controllers\Api\Internal\V1\Knowledge\KnowledgeDocumentController;
use App\Http\Controllers\Api\Internal\V1\Knowledge\KnowledgeSearchController;
use App\Http\Controllers\Api\Internal\V1\Knowledge\KnowledgeSourceAppController;
use App\Http\Controllers\Api\Internal\V1\Knowledge\KnowledgeSourceController;
use App\Http\Controllers\Api\Internal\V1\Knowledge\KnowledgeSourceDocumentController;
use App\Http\Controllers\Api\Internal\V1\Knowledge\KnowledgeSourceOptionController;
use App\Http\Controllers\Api\Internal\V1\Knowledge\KnowledgeSourceSyncController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Knowledge Base
|--------------------------------------------------------------------------
|
| A workspace's knowledge: documents and their chunks, search,
| collections, and the sources kept in sync from connected apps and web
| pages.
|
*/

Route::prefix('workspaces/{workspace}/knowledge-base')->whereUuid('workspace')->middleware(['auth:api', 'workspace.member'])->as('knowledge-base.')->group(function (): void {
    Route::get('/', [KnowledgeChunkController::class, 'index'])->name('index');
    Route::post('/', [KnowledgeChunkController::class, 'store'])->name('store');
    Route::post('search', KnowledgeSearchController::class)->middleware('throttle:30,1')->name('search');
    Route::get('document', [KnowledgeDocumentController::class, 'show'])->name('document');
    Route::delete('document', [KnowledgeDocumentController::class, 'destroy'])->name('document.destroy');
    Route::get('collections', [KnowledgeCollectionController::class, 'index'])->name('collections.index');
    Route::delete('collections/{collection}', [KnowledgeCollectionController::class, 'destroy'])->name('collections.destroy');
    Route::get('sources', [KnowledgeSourceController::class, 'index'])->name('sources.index');
    Route::get('sources/apps', [KnowledgeSourceAppController::class, 'index'])->name('sources.apps');
    Route::get('sources/options', [KnowledgeSourceOptionController::class, 'index'])->middleware('throttle:60,1')->name('sources.options');
    Route::post('sources', [KnowledgeSourceController::class, 'store'])->middleware('throttle:30,1')->name('sources.store');
    Route::patch('sources/{knowledgeSource}', [KnowledgeSourceController::class, 'update'])->whereUuid('knowledgeSource')->name('sources.update');
    Route::delete('sources/{knowledgeSource}', [KnowledgeSourceController::class, 'destroy'])->whereUuid('knowledgeSource')->name('sources.destroy');
    Route::get('sources/{knowledgeSource}/documents', [KnowledgeSourceDocumentController::class, 'index'])->whereUuid('knowledgeSource')->name('sources.documents');
    Route::post('sources/{knowledgeSource}/sync', [KnowledgeSourceSyncController::class, 'store'])->whereUuid('knowledgeSource')->middleware('throttle:10,1')->name('sources.sync');
    Route::delete('{documentEmbedding}', [KnowledgeChunkController::class, 'destroy'])->whereUuid('documentEmbedding')->name('destroy');
});
