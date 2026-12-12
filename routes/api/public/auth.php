<?php

declare(strict_types=1);

use App\Http\Controllers\Api\Public\V1\Auth\MeController;
use Illuminate\Support\Facades\Route;

Route::get('me', [MeController::class, 'show'])->name('me');
